<?php

declare(strict_types=1);

namespace App\Service\Ticket\Claude;

use App\Dto\Odoo\OdooStage;
use App\Dto\Ticket\ChosenStage;
use App\Dto\Ticket\PostedNote;
use App\Dto\Ticket\PostedNoteChange;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketText;
use App\Entity\Ticket;
use App\Entity\TicketEntry;
use App\Entity\TicketNote;
use App\Entity\User;
use App\Enum\OutgoingState;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\TicketNoteRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\File\FileUploads;
use App\Service\Ticket\File\TicketFiles;
use App\Service\Ticket\Markdown\ClaudeTextCleaner;
use App\Service\Ticket\Note\TicketNoteEditor;
use App\Service\Ticket\Note\TicketNotePoster;
use App\Service\Ticket\Note\TicketNotes;
use App\Service\Ticket\Stage\OdooStageReader;
use App\Service\Ticket\Stage\StageChoice;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The internal notes Claude writes.
 *
 * Claude does not remember the id of a note whose answer got lost. So the same text for the same ticket is the same note,
 * and sending it again finishes the first attempt.
 */
final readonly class ClaudeNotes
{
    // How long a posted note is recognized.
    private const string REPEATABLE = '-1 hour';

    private const int SHOWN_LENGTH = 100;

    public function __construct(
        private OdooConfiguration $configuration,
        private OdooAccount $odooAccount,
        private OdooStageReader $stageReader,
        private StageChoice $stageChoice,
        private TicketNotes $notes,
        private TicketNotePoster $poster,
        private TicketNoteEditor $noteEditor,
        private TicketLinks $links,
        private FileUploads $uploads,
        private ClaudeTextCleaner $cleaner,
        private TicketNoteRepository $noteRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<int>        $files ids of uploads for this ticket
     * @param ChosenStage|null $stage the stage the ticket gets afterwards
     *
     * @throws ApiProblemException if the note was not posted, or it is not known whether it was
     * @throws OdooException
     */
    public function post(TicketEntry $entry, string $text, array $files = [], ?ChosenStage $stage = null): PostedNote
    {
        $this->configuration->requireWriting();
        $this->checkText($text);
        $user = $entry->getUser();
        $ticket = $entry->getTicket();
        $hash = hash('sha256', trim($text));
        $files = array_values(array_unique($files));
        sort($files);

        if (\count($files) > TicketFiles::MAX_FILES) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'too_many_files', \sprintf('A note can have %d files at most.', TicketFiles::MAX_FILES));
        }

        $note = $this->find($entry, $hash, $files, $stage?->id);

        if (!$note instanceof TicketNote) {
            $this->checkStage($user, $ticket, $stage);
            $note = $this->findOrCreate($entry, $hash, $this->links->restore($user, $ticket, $text), $files, $stage?->id);
        }

        try {
            $problem = $this->poster->post($user, (int) $note->getId(), $stage);
        } catch (\Throwable $exception) {
            $this->discardUnsent($user, $note);

            throw $exception;
        }

        $messageId = $note->getOdooMessageId() ?? throw new \LogicException('A posted note has the id of its message.');

        if (!$stage instanceof ChosenStage) {
            return new PostedNote($messageId);
        }

        // Also after a repeated call, which does not try the change again.
        try {
            $current = $this->stageReader->read($this->odooAccount->createClient($user), $ticket->getType(), $ticket->getOdooId())->current;
        } catch (ApiProblemException|OdooException) {
            $current = null;
        }

        return new PostedNote($messageId, $current?->name, $current?->id === $stage->id, $problem);
    }

    /**
     * Before the note is posted, it could say something about the stage. If somebody has changed the stage meanwhile, the
     * note is posted and the stage stays.
     */
    private function checkStage(User $user, Ticket $ticket, ?ChosenStage $stage): void
    {
        if (!$stage instanceof ChosenStage) {
            return;
        }

        $current = $this->stageReader->read($this->odooAccount->createClient($user), $ticket->getType(), $ticket->getOdooId());

        if ($current->current?->id !== $stage->seen || $current->current?->id === $stage->id) {
            return;
        }

        if (!array_any($this->stageChoice->findOptions($current), static fn (OdooStage $option): bool => $option->id === $stage->id)) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'stage_unavailable', \sprintf('The ticket cannot go to stage %d.', $stage->id));
        }
    }

    /**
     * @throws ApiProblemException if the user may not change the message
     * @throws OdooException
     */
    public function read(User $user, Ticket $ticket, int $messageId): TicketText
    {
        $note = $this->noteEditor->getText($user, $ticket->getType(), $ticket->getOdooId(), $messageId);

        return new TicketText(null === $note->text ? null : $this->cleaner->clean($note->text), $note->hash, $note->losses);
    }

    /**
     * @throws ApiProblemException if nothing was written, or it is not known whether it was
     * @throws OdooException
     */
    public function change(User $user, Ticket $ticket, int $messageId, string $version, string $text, bool $acceptFormattingLoss): void
    {
        $this->configuration->requireWriting();
        $this->checkText($text);
        $note = $this->noteEditor->getText($user, $ticket->getType(), $ticket->getOdooId(), $messageId);

        if (!TextVersion::isOf($version, $note->hash)) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, 'note_changed', 'The note was changed in Odoo meanwhile.');
        }

        if (null === $note->text) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'text_too_long', 'The note is too long to be changed here.');
        }

        $this->noteEditor->change($user, $ticket->getType(), $ticket->getOdooId(), $messageId, new PostedNoteChange(
            $this->links->restore($user, $ticket, $text, $note->text),
            $note->hash,
            $acceptFormattingLoss,
        ));
    }

    private function checkText(string $text): void
    {
        if ('' === trim($text)) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'text_empty', 'The note is empty.');
        }

        if (mb_strlen($text) > TicketDraftRequest::MAX_TEXT_LENGTH) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'text_too_long', 'The note is too long.');
        }
    }

    /**
     * Two calls at once would both find no note. So the second one waits for the first here.
     *
     * @param list<int> $files
     */
    private function findOrCreate(TicketEntry $entry, string $hash, string $text, array $files, ?int $stageId): TicketNote
    {
        $ticket = $entry->getTicket();
        $result = $this->entityManager->wrapInTransaction(function () use ($entry, $ticket, $hash, $text, $files, $stageId): TicketNote|ApiProblemException {
            $this->entityManager->lock($entry, LockMode::PESSIMISTIC_WRITE);

            try {
                $note = $this->find($entry, $hash, $files, $stageId);
            } catch (ApiProblemException $exception) {
                // Thrown here it would close the entity manager.
                return $exception;
            }

            if (!$note instanceof TicketNote) {
                $note = $this->notes->get($entry->getUser(), $this->notes->create($entry->getUser(), $ticket->getType(), $ticket->getOdooId(), $text));
                $note->markAsWrittenByClaude($hash, $files, $stageId);
                $problem = $this->uploads->moveToNote($entry->getUser(), $note, $files);

                if ($problem instanceof ApiProblemException) {
                    $this->entityManager->remove($note);

                    return $problem;
                }
            }

            return $note;
        });

        return $result instanceof ApiProblemException ? throw $result : $result;
    }

    /**
     * @param list<int> $files
     *
     * @throws ApiProblemException if the note has other files or another stage, or it is not known whether a note with another text arrived, it could be this one reworded
     */
    private function find(TicketEntry $entry, string $hash, array $files, ?int $stageId): ?TicketNote
    {
        $now = $this->clock->now();
        $notes = $this->noteRepository->findOfClaude($entry->getUser(), $entry->getTicket(), $now->modify(self::REPEATABLE));

        foreach ($notes as $note) {
            if ($note->getAssistantTextHash() === $hash) {
                if ($note->getAssistantFiles() !== $files) {
                    throw new ApiProblemException(Response::HTTP_CONFLICT, 'files_differ', 'You have already written a note with this text, but with other files.');
                }

                return $note->getAssistantStageId() === $stageId ? $note : throw new ApiProblemException(Response::HTTP_CONFLICT, 'stage_differs', 'You have already written a note with this text, but with another stage or none.');
            }
        }

        foreach ($notes as $note) {
            if (\in_array($note->getState($now), [OutgoingState::Unclear, OutgoingState::Posting], true)) {
                throw new ApiProblemException(Response::HTTP_CONFLICT, 'other_note_unclear', \sprintf('It is not known yet whether the note that starts with "%s" arrived.', mb_substr($note->getText(), 0, self::SHOWN_LENGTH)));
            }
        }

        return null;
    }

    /**
     * Claude still has the text. In the workspace the note would only wait for the user.
     */
    private function discardUnsent(User $user, TicketNote $note): void
    {
        try {
            $this->notes->discard($user, (int) $note->getId(), keepsFiles: true);
        } catch (ApiProblemException) {
            // It may be in Odoo.
        }
    }
}
