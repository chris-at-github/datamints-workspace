<?php

declare(strict_types=1);

namespace App\Service\Ticket\Claude;

use App\Dto\Ticket\CreatedTicket;
use App\Dto\Ticket\TicketDraftChange;
use App\Dto\Ticket\TicketDraftRequest;
use App\Entity\TicketDraft;
use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\TicketDraftState;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\TicketDraftRepository;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\TicketCreator;
use App\Service\Ticket\TicketDrafts;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creates subtasks for Claude through a draft, so a lost answer leads to no second one.
 */
final readonly class ClaudeSubtasks
{
    // How long the same title is the same subtask.
    private const string REPEATABLE = '-1 hour';

    public function __construct(
        private OdooConfiguration $configuration,
        private TicketDrafts $drafts,
        private TicketCreator $creator,
        private TicketLinks $links,
        private TicketDraftRepository $draftRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ApiProblemException if there is no subtask, or it is not known whether there is one
     * @throws OdooException
     */
    public function create(TicketEntry $parent, string $title, string $description, string $internalDescription): CreatedTicket
    {
        $this->configuration->requireWriting();
        $title = trim((string) preg_replace('~\s+~u', ' ', $title));
        $this->checkTexts($title, $description, $internalDescription);
        $user = $parent->getUser();

        if (TicketType::Project !== $parent->getTicket()->getType()) {
            throw $this->createException('parent_is_helpdesk', 'A helpdesk ticket cannot have subtasks.');
        }

        $draft = $this->find($parent, $title);
        $isNew = !$draft instanceof TicketDraft;

        if (!$draft instanceof TicketDraft) {
            $this->drafts->getParent($user, $parent->getTicket()->getOdooId());
            $change = $this->createChange($user, $parent, $title, $description, $internalDescription);
            $draft = $this->findOrCreate($parent, $title, $change);
        }

        try {
            return $this->creator->create($user, (int) $draft->getId(), $draft->getVersion());
        } catch (\Throwable $exception) {
            // An older one may have been changed by the user.
            if ($isNew) {
                $this->deleteUnused($user, $draft);
            }

            throw $exception;
        }
    }

    private function checkTexts(string $title, string $description, string $internalDescription): void
    {
        if ('' === $title) {
            throw $this->createException('text_empty', 'The title is empty.');
        }

        if (mb_strlen($title) > TicketDraftRequest::MAX_TITLE_LENGTH || max(mb_strlen($description), mb_strlen($internalDescription)) > TicketDraftRequest::MAX_TEXT_LENGTH) {
            throw $this->createException('text_too_long', 'The title or a description is too long.');
        }
    }

    private function createChange(User $user, TicketEntry $parent, string $title, string $description, string $internalDescription): TicketDraftChange
    {
        return new TicketDraftChange(
            $title,
            $this->links->restore($user, $parent->getTicket(), trim($description)),
            $this->links->restore($user, $parent->getTicket(), trim($internalDescription)),
        );
    }

    /**
     * Two calls at once would both find no draft. So the second one waits for the first here.
     */
    private function findOrCreate(TicketEntry $parent, string $title, TicketDraftChange $change): TicketDraft
    {
        $result = $this->entityManager->wrapInTransaction(function () use ($parent, $title, $change): TicketDraft|ApiProblemException {
            $this->entityManager->lock($parent, LockMode::PESSIMISTIC_WRITE);

            try {
                $draft = $this->find($parent, $title);
            } catch (ApiProblemException $exception) {
                // Thrown here it would close the entity manager.
                return $exception;
            }

            if (!$draft instanceof TicketDraft) {
                $now = $this->clock->now();
                $draft = new TicketDraft($parent->getUser(), $title, '', $parent->getTicket(), $now);
                $draft->change($change, null, $now);
                $draft->markAsWrittenByClaude();
                $this->entityManager->persist($draft);
            }

            return $draft;
        });

        return $result instanceof ApiProblemException ? throw $result : $result;
    }

    /**
     * @throws ApiProblemException if a subtask of Claude below this parent is not confirmed, it could be this one
     */
    private function find(TicketEntry $parent, string $title): ?TicketDraft
    {
        $now = $this->clock->now();
        $drafts = $this->draftRepository->findSubtasksOfClaude($parent->getUser(), $parent->getTicket(), $now->modify(self::REPEATABLE));

        foreach ($drafts as $draft) {
            if (\in_array($draft->getState($now), [TicketDraftState::Creating, TicketDraftState::Unclear], true)) {
                throw new ApiProblemException(Response::HTTP_CONFLICT, 'creation_unclear', \sprintf('It is not known yet whether the subtask "%s" was created.', $draft->getTitle()));
            }
        }

        // Also an open one: another call may be about to create it, or the user has said that the subtask does not exist.
        return array_find($drafts, static fn (TicketDraft $draft): bool => $draft->getTitle() === $title);
    }

    /**
     * Claude still has the texts. In the workspace the draft would only wait for the user.
     */
    private function deleteUnused(User $user, TicketDraft $draft): void
    {
        try {
            $this->drafts->delete($user, (int) $draft->getId());
        } catch (ApiProblemException) {
            // The subtask may exist.
        }
    }

    private function createException(string $code, string $message): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, $code, $message);
    }
}
