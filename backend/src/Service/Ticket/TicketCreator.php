<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooTicket;
use App\Dto\Ticket\CreatedTicket;
use App\Dto\Ticket\TicketReference;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\User;
use App\Enum\TicketCreationWarning;
use App\Enum\TicketDraftState;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRejectedException;
use App\Exception\Odoo\OdooUnauthorizedException;
use App\Repository\McpCallRepository;
use App\Repository\TicketDraftRepository;
use App\Repository\TicketFileRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooClient;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creates the ticket of a draft in Odoo, at most once.
 *
 * The state of the draft is saved before and after the call. If the answer gets lost, the draft is unclear until the
 * user says whether the ticket exists.
 */
final readonly class TicketCreator
{
    public function __construct(
        private OdooConfiguration $configuration,
        private OdooAccount $odooAccount,
        private OdooTicketDefaults $defaults,
        private OdooTicketWriter $ticketWriter,
        private OdooTicketReader $ticketReader,
        private OdooHtmlWriter $htmlWriter,
        private TicketList $ticketList,
        private TicketReleases $releases,
        private TicketDrafts $drafts,
        private TicketDraftLock $lock,
        private TicketDraftRepository $draftRepository,
        private TicketFileRepository $fileRepository,
        private McpCallRepository $callRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * If the ticket was created before but could not be read, only the rest is done.
     *
     * @param int $version of the draft that was read, so no ticket gets texts nobody has seen
     *
     * @throws ApiProblemException
     * @throws OdooException
     */
    public function create(User $user, int $draftId, int $version): CreatedTicket
    {
        $this->configuration->requireWriting();
        $draft = $this->drafts->get($user, $draftId);
        $client = $this->odooAccount->createClient($user);

        if (TicketDraftState::Created !== $draft->getState($this->clock->now())) {
            $this->createInOdoo($client, $draft, $version);
        }

        return $this->finish($client, $draft);
    }

    /**
     * Tickets in Odoo an unclear draft may have become.
     *
     * @return list<TicketReference>
     *
     * @throws ApiProblemException if the draft is not unclear
     * @throws OdooException
     */
    public function findMatches(User $user, int $draftId): array
    {
        $draft = $this->drafts->get($user, $draftId);

        if (TicketDraftState::Unclear !== $draft->getState($this->clock->now())) {
            throw $this->createNotUnclearException();
        }

        return array_map(TicketReference::fromOdoo(...), $this->searchMatches($user, $draft));
    }

    /**
     * @throws ApiProblemException if the draft is not unclear or the ticket does not match it
     * @throws OdooException
     */
    public function link(User $user, int $draftId, int $odooId): CreatedTicket
    {
        $this->configuration->requireWriting();
        $matches = $this->findMatches($user, $draftId);

        if (!array_any($matches, static fn (TicketReference $match): bool => $match->id === $odooId)) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'ticket_does_not_match', 'The ticket does not belong to this draft.');
        }

        $draft = $this->drafts->get($user, $draftId);
        $isLinked = $this->lock->run($draft, function (TicketDraft $draft) use ($odooId): bool {
            if (TicketDraftState::Unclear !== $draft->getState($this->clock->now())) {
                return false;
            }

            $draft->completeCreation($odooId);

            return true;
        });

        return $isLinked ? $this->finish($this->odooAccount->createClient($user), $draft) : throw $this->createNotUnclearException();
    }

    /**
     * Opens an unclear draft again, because the user did not find a ticket.
     *
     * @throws ApiProblemException if the draft is not unclear or Odoo may still be working on it
     */
    public function reopen(User $user, int $draftId): void
    {
        $problem = $this->lock->run($this->drafts->get($user, $draftId), function (TicketDraft $draft): ?ApiProblemException {
            $now = $this->clock->now();

            if (TicketDraftState::Unclear !== $draft->getState($now)) {
                return $this->createNotUnclearException();
            }

            if ($now < $draft->getCreationEndsAt()) {
                return new ApiProblemException(Response::HTTP_CONFLICT, 'creation_may_be_running', 'Odoo may still be creating the ticket.');
            }

            $draft->reopen();

            return null;
        });

        if ($problem instanceof ApiProblemException) {
            throw $problem;
        }
    }

    private function createInOdoo(OdooClient $client, TicketDraft $draft, int $version): void
    {
        $startedAt = $this->start($draft, $version);

        try {
            $type = $draft->getTargetType() ?? throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'draft_without_target', 'The draft needs a team or a project.');
            $values = [...$this->defaults->read($client, $draft), ...$this->getTexts($draft)];
        } catch (\Throwable $exception) {
            // Nothing was written yet.
            $this->whileAttempt($draft, $startedAt, static fn (TicketDraft $draft) => $draft->reopen());

            throw $exception;
        }

        $startedAt = $this->restartTime($draft, $startedAt);

        try {
            $odooId = $this->ticketWriter->create($client, $type, $values);
        } catch (OdooRejectedException $exception) {
            $this->whileAttempt($draft, $startedAt, static fn (TicketDraft $draft) => $draft->reopen());

            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'ticket_rejected', $exception->reason, $exception);
        } catch (OdooUnauthorizedException $exception) {
            $this->whileAttempt($draft, $startedAt, static fn (TicketDraft $draft) => $draft->reopen());

            throw $exception;
        } catch (\Throwable $exception) {
            $this->whileAttempt($draft, $startedAt, static fn (TicketDraft $draft) => $draft->markUnclear());

            throw new ApiProblemException(Response::HTTP_BAD_GATEWAY, 'creation_unclear', 'Odoo did not confirm whether the ticket was created.', $exception);
        }

        if (!$this->whileAttempt($draft, $startedAt, static fn (TicketDraft $draft) => $draft->completeCreation($odooId))) {
            $this->logger->critical('Odoo created a ticket, but its draft no longer waited for it.', ['draft' => $draft->getId(), 'model' => $type->getModel(), 'odooId' => $odooId]);

            throw $this->createLockedException();
        }
    }

    /**
     * @return \DateTimeImmutable the start time, which identifies this attempt
     */
    private function start(TicketDraft $draft, int $version): \DateTimeImmutable
    {
        $result = $this->drafts->whileOpen($draft, fn (TicketDraft $draft): \DateTimeImmutable|ApiProblemException => $version === $draft->getVersion()
            ? $draft->startCreation($this->clock->now())
            : $this->drafts->createOutdatedException());

        return $result instanceof ApiProblemException ? throw $result : $result;
    }

    /**
     * The time until a draft counts as unclear starts with the call that creates the ticket. Slow calls before it could
     * have used it up, and the user could have opened the draft and started again since.
     */
    private function restartTime(TicketDraft $draft, \DateTimeImmutable $startedAt): \DateTimeImmutable
    {
        return $this->lock->run(
            $draft,
            fn (TicketDraft $draft): ?\DateTimeImmutable => $draft->isInAttempt($startedAt) ? $draft->startCreation($this->clock->now()) : null,
        ) ?? throw $this->createLockedException();
    }

    /**
     * @param \Closure(TicketDraft): void $change
     *
     * @return bool false if the draft no longer belongs to this attempt
     */
    private function whileAttempt(TicketDraft $draft, \DateTimeImmutable $startedAt, \Closure $change): bool
    {
        return $this->lock->run($draft, static function (TicketDraft $draft) use ($startedAt, $change): bool {
            if (!$draft->isInAttempt($startedAt)) {
                return false;
            }

            $change($draft);

            return true;
        });
    }

    /**
     * @return array<string, string>
     */
    private function getTexts(TicketDraft $draft): array
    {
        $title = trim($draft->getTitle());

        if ('' === $title) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'draft_without_title', 'The draft needs a title.');
        }

        $description = $this->htmlWriter->fromMarkdown($draft->getDescription());

        if ($draft->includesRawText() && '' !== $draft->getRawText()) {
            $description .= $this->htmlWriter->fromRawText($draft->getRawText());
        }

        return [
            'name' => $title,
            'description' => $description,
            'internal_description' => $this->htmlWriter->fromMarkdown($draft->getInternalDescription()),
        ];
    }

    /**
     * The ticket exists. What fails from here on must not lead to a second one.
     */
    private function finish(OdooClient $client, TicketDraft $draft): CreatedTicket
    {
        $type = $draft->getTargetType();
        $odooId = $draft->getOdooId();

        if (!$type instanceof TicketType || null === $odooId) {
            throw new \LogicException('The draft has no created ticket.');
        }

        // A second click after the first one succeeded.
        if ($draft->getTicket() instanceof Ticket) {
            return new CreatedTicket($type, $odooId, []);
        }

        $warnings = [];

        if ($draft->getParent() instanceof Ticket && !$this->attempt(fn () => $this->ticketWriter->showInProject($client, $odooId))) {
            $warnings[] = TicketCreationWarning::NotInProjectViews;
        }

        if (!$this->attempt(fn () => $this->ticketWriter->completeSaleLine($client, $type, $odooId))) {
            $warnings[] = TicketCreationWarning::SaleLineMissing;
        }

        try {
            $ticket = $this->ticketReader->get($client, $type, $odooId);
        } catch (OdooException|ApiProblemException $exception) {
            throw new ApiProblemException(Response::HTTP_BAD_GATEWAY, 'ticket_not_read', 'The ticket was created, but could not be read from Odoo.', $exception);
        }

        $entry = $this->ticketList->addOdooTicket($draft->getUser(), $ticket);
        $createdTicket = $entry->getTicket();

        // A linked ticket can already be in the archive.
        if ($draft->releasesTicket() && !$entry->isArchived()) {
            $this->releases->release($entry);
        }

        $draft->setTicket($createdTicket);
        $draft->recordActivity($this->clock->now());

        // They wait there for their own transfer, which does not touch the draft.
        foreach ($this->fileRepository->findOfDraft($draft) as $file) {
            $file->moveToTicket($createdTicket);
        }

        $this->entityManager->flush();
        $this->callRepository->moveToTicket($draft, $createdTicket);

        return new CreatedTicket($type, $odooId, $warnings);
    }

    /**
     * @param \Closure(): void $call
     */
    private function attempt(\Closure $call): bool
    {
        try {
            $call();

            return true;
        } catch (OdooException $exception) {
            $this->logger->warning('A created ticket could not be completed in Odoo.', ['exception' => $exception]);

            return false;
        }
    }

    /**
     * @return list<OdooTicket>
     */
    private function searchMatches(User $user, TicketDraft $draft): array
    {
        $type = $draft->getTargetType();
        $startedAt = $draft->getCreationStartedAt();

        if (!$type instanceof TicketType || !$startedAt instanceof \DateTimeImmutable) {
            return [];
        }

        $tickets = $this->ticketReader->findCreatedBy(
            $this->odooAccount->createClient($user),
            $type,
            $user->getOdooId(),
            trim($draft->getTitle()),
            $draft->getParent()?->getOdooId(),
            $draft->getTargetGroup()?->getOdooId(),
            $startedAt,
        );
        $linkedIds = $this->draftRepository->findCreatedOdooIds($user, $type);

        return array_values(array_filter($tickets, static fn (OdooTicket $ticket): bool => !\in_array($ticket->odooId, $linkedIds, true)));
    }

    private function createLockedException(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_CONFLICT, 'draft_locked', 'The draft cannot be changed, its ticket is being created or exists already.');
    }

    private function createNotUnclearException(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_CONFLICT, 'draft_not_unclear', 'It is known whether the ticket of this draft exists.');
    }
}
