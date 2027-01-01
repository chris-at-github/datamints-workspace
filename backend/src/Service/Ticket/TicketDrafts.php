<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooReference;
use App\Dto\Ticket\TicketDescription;
use App\Dto\Ticket\TicketDraftChange;
use App\Dto\Ticket\TicketDraftDetails;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketDraftTarget;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\TicketEntry;
use App\Entity\TicketFile;
use App\Entity\User;
use App\Enum\TicketDraftState;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\TicketDraftRepository;
use App\Repository\TicketEntryRepository;
use App\Repository\TicketFileRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Ticket\File\TicketFileStorage;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The drafts of a user.
 */
final readonly class TicketDrafts
{
    public function __construct(
        private OdooAccount $odooAccount,
        private OdooTicketReader $ticketReader,
        private TicketFinder $ticketFinder,
        private TicketDraftLock $lock,
        private OdooHtmlWriter $htmlWriter,
        private OdooHtmlCleaner $htmlCleaner,
        private TicketDraftRepository $draftRepository,
        private TicketEntryRepository $entryRepository,
        private TicketFileRepository $fileRepository,
        private TicketFileStorage $fileStorage,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ApiProblemException if the draft does not exist or belongs to another user
     */
    public function get(User $user, int $id): TicketDraft
    {
        return $this->draftRepository->findOneOfUser($user, $id)
            ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'draft_not_found', 'There is no such draft.');
    }

    public function getDetails(User $user, int $id): TicketDraftDetails
    {
        return $this->toDetails($this->get($user, $id));
    }

    /**
     * @throws ApiProblemException if the draft is empty or the parent cannot have a subtask of the user
     * @throws OdooException
     */
    public function create(User $user, TicketDraftRequest $request): TicketDraftDetails
    {
        $title = trim($request->title);
        $rawText = trim($request->rawText);

        // A subtask starts empty, its parent already says what it is about.
        if (null === $request->parentId && '' === $title && '' === $rawText) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'draft_empty', 'A draft needs a title or a raw text.');
        }

        $parent = null === $request->parentId ? null : $this->getParent($user, $request->parentId);
        $draft = new TicketDraft($user, $title, $rawText, $parent, $this->clock->now());
        $this->entityManager->persist($draft);
        $this->entityManager->flush();

        return $this->toDetails($draft);
    }

    /**
     * @param bool $byAssistant whether the user can undo the change
     *
     * @throws ApiProblemException if the draft is locked, was changed since it was read or the target does not fit
     * @throws OdooException
     */
    public function change(User $user, int $id, TicketDraftChange $change, bool $byAssistant = false): TicketDraftDetails
    {
        $draft = $this->get($user, $id);
        $targetGroup = null;

        if ($change->target instanceof TicketDraftTarget) {
            if ($draft->getParent() instanceof Ticket) {
                throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'subtask_target', 'A subtask belongs to the project of its parent task.');
            }

            $targetGroup = $this->ticketFinder->useGroup($user, $change->target->type, $change->target->id);
        }

        $result = $this->whileOpen($draft, function (TicketDraft $draft) use ($change, $targetGroup, $byAssistant): TicketDraftDetails|ApiProblemException {
            $isOutdated = null !== $change->version && $change->version !== $draft->getVersion();

            // A change that is there already was sent again, e.g. because the browser lost the answer.
            if ($isOutdated && (null !== $change->archived || $draft->isChangedBy($change, $targetGroup))) {
                return $this->createOutdatedException();
            }

            if ($byAssistant) {
                $draft->changeByClaude($change, $targetGroup, $this->clock->now());
            } else {
                $draft->change($change, $targetGroup, $this->clock->now());
            }

            return $this->toDetails($draft);
        });

        return $result instanceof ApiProblemException ? throw $result : $result;
    }

    /**
     * @throws ApiProblemException if the draft is locked
     */
    public function delete(User $user, int $id): void
    {
        $storageNames = $this->whileOpen($this->get($user, $id), function (TicketDraft $draft): array {
            $files = $this->fileRepository->findOfDraft($draft);
            array_map($this->entityManager->remove(...), [...$files, $draft]);

            return array_map(static fn (TicketFile $file): string => $file->getStorageName(), $files);
        });
        $this->fileStorage->delete($storageNames);
    }

    /**
     * Shows Markdown the way it will look as a description.
     */
    public function preview(string $markdown): TicketDescription
    {
        return new TicketDescription($this->htmlCleaner->clean($this->htmlWriter->fromMarkdown($markdown)));
    }

    public function createLockedException(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_CONFLICT, 'draft_locked', 'The draft cannot be changed, its ticket is being created or exists already.');
    }

    public function createOutdatedException(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_CONFLICT, 'draft_outdated', 'The draft was changed since it was read.');
    }

    private function toDetails(TicketDraft $draft): TicketDraftDetails
    {
        return TicketDraftDetails::fromDraft($draft, $this->fileRepository->findOfDraft($draft), $this->clock->now());
    }

    /**
     * Never call another system in the action, see TicketDraftLock.
     *
     * @template T
     *
     * @param \Closure(TicketDraft): T $action
     *
     * @return T
     *
     * @throws ApiProblemException if the ticket is being created or exists already
     */
    public function whileOpen(TicketDraft $draft, \Closure $action): mixed
    {
        $results = $this->lock->run($draft, fn (TicketDraft $draft): array => TicketDraftState::Open === $draft->getState($this->clock->now()) ? [$action($draft)] : []);

        if ([] === $results) {
            throw $this->createLockedException();
        }

        return $results[0];
    }

    /**
     * @throws ApiProblemException if the task is not in the list or is a subtask itself
     * @throws OdooException
     */
    public function getParent(User $user, int $odooId): Ticket
    {
        $entry = $this->entryRepository->findOneOfUser($user, TicketType::Project, $odooId);

        if (!$entry instanceof TicketEntry || $entry->isArchived()) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'parent_not_in_list', 'The parent task is not in your list.');
        }

        if ($this->ticketReader->get($this->odooAccount->createClient($user), TicketType::Project, $odooId)->parent instanceof OdooReference) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'parent_is_subtask', 'A subtask cannot have subtasks.');
        }

        return $entry->getTicket();
    }
}
