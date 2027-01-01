<?php

declare(strict_types=1);

namespace App\Service\Ticket\Claude;

use App\Dto\Odoo\OdooGroup;
use App\Dto\Ticket\DraftPassage;
use App\Dto\Ticket\ListedDraft;
use App\Dto\Ticket\TicketDraftChange;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketDraftTarget;
use App\Dto\Ticket\TicketDraftTexts;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\TicketGroup;
use App\Entity\User;
use App\Enum\TicketField;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\TicketDraftRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Ticket\Markdown\ClaudeTextCleaner;
use App\Service\Ticket\Markdown\TicketLinkRestorer;
use App\Service\Ticket\OdooGroupReader;
use App\Service\Ticket\TicketDrafts;
use App\Service\Ticket\TicketFinder;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The open drafts of a user for Claude, which creates new ones and changes them, but never creates their tickets.
 */
final readonly class ClaudeDrafts
{
    public const int MAX_TARGETS = 10;

    // How long the same call is the same draft.
    private const string REPEATABLE = '-1 hour';

    public function __construct(
        private TicketDrafts $drafts,
        private TicketDraftRepository $draftRepository,
        private TicketFinder $finder,
        private OdooAccount $odooAccount,
        private OdooGroupReader $groupReader,
        private ClaudeTextCleaner $cleaner,
        private TicketLinkRestorer $linkRestorer,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<ListedDraft> the latest activity first
     */
    public function findOpen(User $user): array
    {
        return array_map(fn (TicketDraft $draft): ListedDraft => ListedDraft::fromDraft($draft, $this->clock->now()), $this->draftRepository->findOfUser($user, false));
    }

    /**
     * @throws ApiProblemException if the user has no such draft, or it is in the archive or a ticket
     */
    public function get(User $user, int $id): TicketDraft
    {
        $draft = $this->drafts->get($user, $id);
        $ticket = $draft->getTicket();

        // The number is no secret, it is the draft of the user. The content of the ticket still needs a release.
        if ($ticket instanceof Ticket) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, 'draft_is_ticket', \sprintf('The user has created the ticket in Odoo, draft %d is now ticket %s (type "%s").', $id, $ticket->getNumber(), $ticket->getType()->value));
        }

        return $draft->isArchived() ? throw new ApiProblemException(Response::HTTP_CONFLICT, 'draft_archived', \sprintf('Draft %d is in the archive.', $id)) : $draft;
    }

    /**
     * Names can be those of customers, so only a real search finds them.
     *
     * @return list<OdooGroup> one more than MAX_TARGETS if there are more
     *
     * @throws ApiProblemException if the search term is too short
     * @throws OdooException
     */
    public function findTargets(User $user, TicketType $type, string $query): array
    {
        // Without wildcards, which would find everything.
        $query = trim(str_replace(['%', '_', '\\'], ' ', $query));

        if (preg_match_all('~[\p{L}\p{N}]~u', $query) < 2) {
            throw $this->createException('search_too_short', 'Search for at least two letters or digits.');
        }

        return $this->groupReader->search($this->odooAccount->createClient($user), $type, $query, self::MAX_TARGETS + 1);
    }

    /**
     * The same call within an hour is the same draft, because its answer may have been lost.
     *
     * @throws ApiProblemException if a text does not fit, the target does not exist or there is a draft it could repeat
     * @throws OdooException
     */
    public function create(User $user, TicketDraftTexts $texts, ?TicketDraftTarget $target): TicketDraft
    {
        $texts = new TicketDraftTexts(
            $this->cleanTitle($texts->title),
            $this->linkRestorer->restore(trim($texts->description), ''),
            $this->linkRestorer->restore(trim($texts->internalDescription), ''),
        );
        $this->checkTexts($texts);
        $hash = hash('sha256', serialize([$texts->title, $texts->description, $texts->internalDescription, $target?->type->value, $target?->id]));
        $draft = $this->findRepeated($user, $hash);

        if ($draft instanceof TicketDraft) {
            return $draft;
        }

        $group = $target instanceof TicketDraftTarget ? $this->finder->useGroup($user, $target->type, $target->id) : null;

        // Two calls at once would both find no draft. So the second one waits for the first here.
        $result = $this->entityManager->wrapInTransaction(function () use ($user, $texts, $group, $hash): TicketDraft|ApiProblemException {
            $this->entityManager->lock($user, LockMode::PESSIMISTIC_WRITE);
            $draft = $this->findRepeated($user, $hash);

            if ($draft instanceof TicketDraft) {
                return $draft;
            }

            $similar = $this->findSimilar($user, $texts->title, $group);

            if ($similar instanceof TicketDraft) {
                return new ApiProblemException(Response::HTTP_CONFLICT, 'draft_exists', \sprintf('You have already created draft %d with this title and other content.', $similar->getId()));
            }

            $now = $this->clock->now();
            $draft = new TicketDraft($user, $texts->title, '', null, $now);
            $draft->change(new TicketDraftChange($texts->title, $texts->description, $texts->internalDescription), $group, $now);
            $draft->markAsWrittenByClaude();
            $draft->setAssistantHash($hash);
            $this->entityManager->persist($draft);

            return $draft;
        });

        return $result instanceof ApiProblemException ? throw $result : $result;
    }

    /**
     * @param list<DraftPassage>    $passages
     * @param array<string, string> $texts    whole texts by the value of their field, only for the title or an empty field
     *
     * @return list<string> what has changed
     *
     * @throws ApiProblemException if nothing was changed
     * @throws OdooException
     */
    public function change(User $user, TicketDraft $draft, int $version, array $passages, array $texts, ?TicketDraftTarget $target): array
    {
        if ([] === $passages && [] === $texts && !$target instanceof TicketDraftTarget) {
            throw $this->createException('change_incomplete', 'Pass passages, a text or a target.');
        }

        if ($version !== $draft->getVersion()) {
            throw $this->drafts->createOutdatedException();
        }

        $before = $draft->getTexts();
        $groupBefore = $draft->getTargetGroup();
        $title = $this->changeText($draft, TicketField::Title, $passages, $texts);
        $description = $this->changeText($draft, TicketField::Description, $passages, $texts);
        $internalDescription = $this->changeText($draft, TicketField::InternalDescription, $passages, $texts);
        $this->checkTexts(new TicketDraftTexts($title, $description, $internalDescription));

        // Checks the version again, behind a lock.
        $this->drafts->change($user, (int) $draft->getId(), new TicketDraftChange($title, $description, $internalDescription, target: $target, version: $version), byAssistant: true);

        return array_keys(array_filter([
            TicketField::Title->value => $title !== $before->title,
            TicketField::Description->value => $description !== $before->description,
            TicketField::InternalDescription->value => $internalDescription !== $before->internalDescription,
            'target' => $draft->getTargetGroup() !== $groupBefore,
        ]));
    }

    /**
     * @param list<DraftPassage>    $passages
     * @param array<string, string> $texts
     */
    private function changeText(TicketDraft $draft, TicketField $field, array $passages, array $texts): string
    {
        $current = $this->getText($draft, $field);
        $text = $texts[$field->value] ?? null;
        $own = array_values(array_map(
            static fn (DraftPassage $passage): \App\Dto\Ticket\TicketPassage => $passage->passage,
            array_filter($passages, static fn (DraftPassage $passage): bool => $passage->field === $field),
        ));

        if (null !== $text && [] !== $own) {
            throw $this->createException('change_incomplete', \sprintf('Pass either passages or a whole text for %s.', $field->value));
        }

        if (null === $text && [] === $own) {
            return $current;
        }

        if (TicketField::Title === $field) {
            return $this->cleanTitle($text ?? TextPassages::replace($current, $own));
        }

        // Exactly what Claude has read.
        $shown = $this->cleaner->clean($current);

        // A copy of the raw text can go, the raw text itself stays.
        if (null !== $text && '' !== $shown && $current !== $draft->getRawText()) {
            throw $this->createException('text_not_empty', \sprintf('The field %s already has a text. Name the passages that change.', $field->value));
        }

        return $this->linkRestorer->restore($text ?? TextPassages::replace($shown, $own), $current, [$draft->getRawText(), $draft->getDescription(), $draft->getInternalDescription()]);
    }

    private function getText(TicketDraft $draft, TicketField $field): string
    {
        return match ($field) {
            TicketField::Title => $draft->getTitle(),
            TicketField::Description => $draft->getDescription(),
            TicketField::InternalDescription => $draft->getInternalDescription(),
        };
    }

    private function findRepeated(User $user, string $hash): ?TicketDraft
    {
        return array_find($this->findRecent($user), static fn (TicketDraft $draft): bool => $draft->getAssistantHash() === $hash);
    }

    private function findSimilar(User $user, string $title, ?TicketGroup $group): ?TicketDraft
    {
        return array_find($this->findRecent($user), static fn (TicketDraft $draft): bool => $draft->getTitle() === $title && $draft->getTargetGroup() === $group);
    }

    /**
     * @return list<TicketDraft>
     */
    private function findRecent(User $user): array
    {
        return $this->draftRepository->findCreatedByAssistant($user, $this->clock->now()->modify(self::REPEATABLE));
    }

    private function cleanTitle(string $title): string
    {
        return trim((string) preg_replace('~\s+~u', ' ', $title));
    }

    private function checkTexts(TicketDraftTexts $texts): void
    {
        if ('' === $texts->title) {
            throw $this->createException('text_empty', 'The title is empty.');
        }

        if (mb_strlen($texts->title) > TicketDraftRequest::MAX_TITLE_LENGTH || max(mb_strlen($texts->description), mb_strlen($texts->internalDescription)) > TicketDraftRequest::MAX_TEXT_LENGTH) {
            throw $this->createException('text_too_long', 'The title or a description is too long.');
        }
    }

    private function createException(string $code, string $message): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, $code, $message);
    }
}
