<?php

declare(strict_types=1);

namespace App\Service\Ticket\Note;

use App\Entity\TicketFile;
use App\Entity\TicketNote;
use App\Entity\User;
use App\Enum\TicketNoteState;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRejectedException;
use App\Exception\Odoo\OdooUnauthorizedException;
use App\Repository\TicketFileRepository;
use App\Repository\TicketNoteRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooClient;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\File\OdooFileWriter;
use App\Service\Ticket\File\TicketFileStorage;
use App\Service\Ticket\File\TicketFileUploader;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\TicketEditor;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a note with its files to Odoo, at most once.
 *
 * Every note has a Message-Id before it is sent. If the answer of Odoo gets lost, the next attempt first asks Odoo for
 * a message with this id.
 */
final readonly class TicketNotePoster
{
    public function __construct(
        private OdooConfiguration $configuration,
        private OdooAccount $odooAccount,
        private OdooNoteWriter $noteWriter,
        private OdooFileWriter $fileWriter,
        private TicketFileUploader $uploader,
        private TicketFileStorage $storage,
        private OdooHtmlWriter $htmlWriter,
        private TicketEditor $editor,
        private TicketNotes $notes,
        private TicketNoteRepository $noteRepository,
        private TicketFileRepository $fileRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Does nothing if the note is in Odoo already, e.g. because the browser lost the answer.
     *
     * @throws ApiProblemException if the note was not posted, or it is not known whether it was
     * @throws OdooException
     */
    public function post(User $user, int $id): void
    {
        $this->configuration->requireWriting();
        $note = $this->notes->get($user, $id);
        $ticket = $note->getTicket();
        $now = $this->clock->now();

        if (TicketNoteState::Posted === $note->getState($now)) {
            return;
        }

        $this->editor->getEditableEntry($user, $ticket->getType(), $ticket->getOdooId());

        if ($note->mayBePosting($now)) {
            throw $this->createRunningException();
        }

        $client = $this->odooAccount->createClient($user);

        if (TicketNoteState::Unclear === $note->getState($now)) {
            $messageId = $this->noteWriter->find($client, $ticket->getType(), $ticket->getOdooId(), $note->getMessageKey());

            if (null !== $messageId) {
                $this->confirm($note, $messageId);

                return;
            }
        }

        $this->send($client, $note);
    }

    private function send(OdooClient $client, TicketNote $note): void
    {
        $ticket = $note->getTicket();
        $lostIds = $this->findLostAttachments($client, $note);
        $startedAt = $this->start($note);

        if (!$startedAt instanceof \DateTimeImmutable) {
            return;
        }

        try {
            $attachmentIds = $this->upload($client, $note, $lostIds, $startedAt);
            $html = $this->htmlWriter->fromMarkdown($note->getText());
            $startedAt = $this->restartTime($note, $startedAt);
        } catch (\Throwable $exception) {
            $this->whilePosting($note, $startedAt, static fn (TicketNote $note) => $note->stopPosting());

            throw $exception;
        }

        try {
            $messageId = $this->noteWriter->post($client, $ticket->getType(), $ticket->getOdooId(), $html, $attachmentIds, $note->getMessageKey());
        } catch (OdooRejectedException|OdooUnauthorizedException $exception) {
            $this->whilePosting($note, $startedAt, static fn (TicketNote $note) => $note->stopPosting());

            throw $exception instanceof OdooRejectedException ? new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'note_rejected', $exception->reason, $exception) : $exception;
        } catch (\Throwable $exception) {
            $this->whilePosting($note, $startedAt, static fn (TicketNote $note) => $note->markUnclear());

            throw new ApiProblemException(Response::HTTP_BAD_GATEWAY, 'note_unclear', 'Odoo did not confirm whether the note arrived.', $exception);
        }

        $this->confirm($note, $messageId);
        $this->checkMessageKey($client, $note);
    }

    /**
     * Files of an earlier attempt that a note cannot take over anymore. Odoo cleans up unused ones after a day.
     *
     * @return list<int>
     */
    private function findLostAttachments(OdooClient $client, TicketNote $note): array
    {
        $ids = array_values(array_filter(array_map(static fn (TicketFile $file): ?int => $file->getOdooAttachmentId(), $this->fileRepository->findOfNote($note)), \is_int(...)));

        if ([] === $ids) {
            return [];
        }

        $locations = $this->fileWriter->locate($client, $note->getTicket()->getType(), $note->getTicket()->getOdooId(), $ids);

        return array_values(array_filter($ids, static fn (int $id): bool => false !== ($locations[$id] ?? null)));
    }

    /**
     * @return \DateTimeImmutable|null the start time, which identifies this attempt; null if another request posted the note meanwhile
     */
    private function start(TicketNote $note): ?\DateTimeImmutable
    {
        $startedAt = $this->getTime();
        $result = $this->entityManager->wrapInTransaction(function () use ($note, $startedAt): \DateTimeImmutable|ApiProblemException|null {
            $locked = $this->noteRepository->lockOneOfUser($note->getUser(), (int) $note->getId());

            if (!$locked instanceof TicketNote || $locked->mayBePosting($startedAt)) {
                return $this->createRunningException();
            }

            if (TicketNoteState::Posted === $locked->getState($startedAt)) {
                return null;
            }

            $locked->startPosting($startedAt);

            return $startedAt;
        });

        return $result instanceof ApiProblemException ? throw $result : $result;
    }

    /**
     * One refused file stops the note, because its text may refer to the file.
     *
     * @param list<int>          $lostIds
     * @param \DateTimeImmutable $startedAt changes with every call that writes to Odoo
     *
     * @return list<int> the attachments of the note
     */
    private function upload(OdooClient $client, TicketNote $note, array $lostIds, \DateTimeImmutable &$startedAt): array
    {
        $attachmentIds = [];

        foreach ($this->fileRepository->findOfNote($note) as $file) {
            $attachmentId = $file->getOdooAttachmentId();

            if (null === $attachmentId || \in_array($attachmentId, $lostIds, true)) {
                $startedAt = $this->restartTime($note, $startedAt);
                $attachmentId = $this->uploader->upload($client, $file);
                $file->setOdooAttachmentId($attachmentId);
                $this->entityManager->flush();
            }

            $attachmentIds[] = $attachmentId;
        }

        return $attachmentIds;
    }

    private function confirm(TicketNote $note, int $messageId): void
    {
        $storageNames = [];
        $this->entityManager->wrapInTransaction(function () use ($note, $messageId, &$storageNames): void {
            $locked = $this->noteRepository->lockOneOfUser($note->getUser(), (int) $note->getId());

            if (!$locked instanceof TicketNote) {
                return;
            }

            $locked->confirm($messageId, $this->clock->now());

            foreach ($this->fileRepository->findOfNote($locked) as $file) {
                $storageNames[] = $file->getStorageName();
                $this->entityManager->remove($file);
            }
        });
        $this->storage->delete($storageNames);
        $this->editor->recordActivity($note->getUser(), $note->getTicket()->getType(), $note->getTicket()->getOdooId());
    }

    /**
     * The protection against duplicates relies on Odoo keeping the Message-Id. An update of Odoo could change that.
     */
    private function checkMessageKey(OdooClient $client, TicketNote $note): void
    {
        try {
            $messageId = $this->noteWriter->find($client, $note->getTicket()->getType(), $note->getTicket()->getOdooId(), $note->getMessageKey());

            if ($messageId !== $note->getOdooMessageId()) {
                $this->logger->error('Odoo does not find a posted note by its Message-Id. After a lost answer notes could be posted twice.', ['message' => $note->getOdooMessageId()]);
            }
        } catch (OdooException $exception) {
            $this->logger->warning('The Message-Id of a posted note could not be checked.', ['exception' => $exception]);
        }
    }

    /**
     * The time until the note counts as unclear starts with every call that writes, together the calls can take longer.
     */
    private function restartTime(TicketNote $note, \DateTimeImmutable $startedAt): \DateTimeImmutable
    {
        $now = $this->getTime();

        // A later attempt took over.
        return $this->whilePosting($note, $startedAt, static fn (TicketNote $note) => $note->startPosting($now)) ? $now : throw $this->createRunningException();
    }

    /**
     * Changes the note if it still belongs to this attempt. A later one has another start time.
     *
     * @param \Closure(TicketNote): void $change
     */
    private function whilePosting(TicketNote $note, \DateTimeImmutable $startedAt, \Closure $change): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($note, $startedAt, $change): bool {
            $locked = $this->noteRepository->lockOneOfUser($note->getUser(), (int) $note->getId());

            if (!$locked instanceof TicketNote || !$locked->isInPosting($startedAt)) {
                return false;
            }

            $change($locked);

            return true;
        });
    }

    private function createRunningException(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_CONFLICT, 'note_may_be_posting', 'Odoo may still be working on the note.');
    }

    /**
     * The database stores whole seconds.
     */
    private function getTime(): \DateTimeImmutable
    {
        return $this->clock->now()->setMicrosecond(0);
    }
}
