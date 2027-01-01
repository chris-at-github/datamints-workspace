<?php

declare(strict_types=1);

namespace App\Service\Ticket\Outgoing;

use App\Entity\OutgoingMessage;
use App\Entity\TicketFile;
use App\Enum\MessageKind;
use App\Enum\OutgoingState;
use App\Enum\StageProblem;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRejectedException;
use App\Exception\Odoo\OdooUnauthorizedException;
use App\Repository\CustomerMessageRepository;
use App\Repository\OutgoingMessageRepository;
use App\Repository\TicketFileRepository;
use App\Repository\TicketNoteRepository;
use App\Service\Odoo\OdooClient;
use App\Service\Ticket\File\OdooFileWriter;
use App\Service\Ticket\File\TicketFileStorage;
use App\Service\Ticket\File\TicketFileUploader;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\Stage\StageChanger;
use App\Service\Ticket\TicketEditor;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a note or a message to the customer with its files to Odoo, at most once.
 *
 * Each has a Message-Id before it is sent. If the answer of Odoo gets lost, Odoo is asked for a message with this id.
 */
final readonly class OutgoingMessagePoster
{
    public function __construct(
        private OdooMessageWriter $messageWriter,
        private OdooFileWriter $fileWriter,
        private TicketFileUploader $uploader,
        private TicketFileStorage $storage,
        private OdooHtmlWriter $htmlWriter,
        private StageChanger $stageChanger,
        private TicketEditor $editor,
        private TicketNoteRepository $noteRepository,
        private CustomerMessageRepository $customerMessageRepository,
        private TicketFileRepository $fileRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Asks Odoo after a lost answer.
     *
     * @return bool whether Odoo has the message
     *
     * @throws ApiProblemException if Odoo may still be working on it
     * @throws OdooException
     */
    public function recover(OdooClient $client, OutgoingMessage $message): bool
    {
        $now = $this->clock->now();

        if ($message->mayBePosting($now)) {
            throw $this->createRunningException($message);
        }

        if (OutgoingState::Unclear !== $message->getState($now)) {
            return OutgoingState::Posted === $message->getState($now);
        }

        $messageId = $this->messageWriter->find($client, $message->getTicket()->getType(), $message->getTicket()->getOdooId(), $message->getMessageKey());

        if (null === $messageId) {
            return false;
        }

        $this->confirm($message, $messageId);

        return true;
    }

    /**
     * The caller has asked Odoo for an unclear message before.
     *
     * @param \Closure(OutgoingMessage): ?ApiProblemException $prepare runs while the row is locked, a returned problem stops the message
     *
     * @throws ApiProblemException if it was not posted, or it is not known whether it was
     * @throws OdooException
     */
    public function send(OdooClient $client, OutgoingMessage $message, \Closure $prepare): void
    {
        $ticket = $message->getTicket();
        $lostIds = $this->findLostAttachments($client, $message);
        $startedAt = $this->start($message, $prepare);

        if (!$startedAt instanceof \DateTimeImmutable) {
            return;
        }

        try {
            $attachmentIds = [...$message->getLinkedAttachmentIds(), ...$this->upload($client, $message, $lostIds, $startedAt)];
            $html = $this->htmlWriter->fromMarkdown($message->getText());
            $startedAt = $this->restartTime($message, $startedAt);
        } catch (\Throwable $exception) {
            $this->whilePosting($message, $startedAt, static fn (OutgoingMessage $message) => $message->stopPosting());

            throw $exception;
        }

        try {
            $messageId = $this->messageWriter->post($client, $message->getKind(), $ticket->getType(), $ticket->getOdooId(), $html, $attachmentIds, $message->getMessageKey());
        } catch (OdooRejectedException|OdooUnauthorizedException $exception) {
            $this->whilePosting($message, $startedAt, static fn (OutgoingMessage $message) => $message->stopPosting());

            throw $exception instanceof OdooRejectedException ? $this->createException($message, Response::HTTP_UNPROCESSABLE_ENTITY, 'rejected', $exception->reason, $exception) : $exception;
        } catch (\Throwable $exception) {
            $this->whilePosting($message, $startedAt, static fn (OutgoingMessage $message) => $message->markUnclear());

            throw $this->createException($message, Response::HTTP_BAD_GATEWAY, 'unclear', \sprintf('Odoo did not confirm whether the %s arrived.', $message->getKind()->value), $exception);
        }

        $this->confirm($message, $messageId);
        $this->checkMessageKey($client, $message);
    }

    /**
     * Changes the stage of the ticket as chosen with the message. Tried once, the user sees the problem.
     */
    public function changeStage(OdooClient $client, OutgoingMessage $message): ?StageProblem
    {
        $targetId = $message->getTargetStageId();

        if (null === $targetId) {
            return null;
        }

        $seenId = $message->getSeenStageId();
        $message->chooseStage(null, null);
        $this->entityManager->flush();

        return $this->stageChanger->change($client, $message->getTicket()->getType(), $message->getTicket()->getOdooId(), $targetId, $seenId);
    }

    /**
     * Files of an earlier attempt that a message cannot take over anymore. Odoo cleans up unused ones after a day.
     *
     * @return list<int>
     */
    private function findLostAttachments(OdooClient $client, OutgoingMessage $message): array
    {
        $ids = array_values(array_filter(array_map(static fn (TicketFile $file): ?int => $file->getOdooAttachmentId(), $this->fileRepository->findOfMessage($message)), \is_int(...)));

        if ([] === $ids) {
            return [];
        }

        $locations = $this->fileWriter->locate($client, $message->getTicket()->getType(), $message->getTicket()->getOdooId(), $ids);

        return array_values(array_filter($ids, static fn (int $id): bool => false !== ($locations[$id] ?? null)));
    }

    /**
     * @param \Closure(OutgoingMessage): ?ApiProblemException $prepare
     *
     * @return \DateTimeImmutable|null the start time, which identifies this attempt; null if another request posted it meanwhile
     */
    private function start(OutgoingMessage $message, \Closure $prepare): ?\DateTimeImmutable
    {
        $startedAt = $this->getTime();
        // An exception within the transaction would close the entity manager.
        $result = $this->entityManager->wrapInTransaction(function () use ($message, $prepare, $startedAt): \DateTimeImmutable|ApiProblemException|null {
            $locked = $this->lock($message);

            if (!$locked instanceof OutgoingMessage || $locked->mayBePosting($startedAt)) {
                return $this->createRunningException($message);
            }

            if (OutgoingState::Posted === $locked->getState($startedAt)) {
                return null;
            }

            $problem = $prepare($locked);

            if ($problem instanceof ApiProblemException) {
                return $problem;
            }

            $locked->startPosting($startedAt);

            return $startedAt;
        });

        return $result instanceof ApiProblemException ? throw $result : $result;
    }

    /**
     * One refused file stops the message, because its text may refer to the file.
     *
     * @param list<int>          $lostIds
     * @param \DateTimeImmutable $startedAt changes with every call that writes to Odoo
     *
     * @return list<int> the new attachments of the message
     */
    private function upload(OdooClient $client, OutgoingMessage $message, array $lostIds, \DateTimeImmutable &$startedAt): array
    {
        $attachmentIds = [];

        foreach ($this->fileRepository->findOfMessage($message) as $file) {
            $attachmentId = $file->getOdooAttachmentId();

            if (null === $attachmentId || \in_array($attachmentId, $lostIds, true)) {
                $startedAt = $this->restartTime($message, $startedAt);
                $attachmentId = $this->uploader->upload($client, $file);
                $file->setOdooAttachmentId($attachmentId);
                $this->entityManager->flush();
            }

            $attachmentIds[] = $attachmentId;
        }

        return $attachmentIds;
    }

    private function confirm(OutgoingMessage $message, int $messageId): void
    {
        $storageNames = [];
        $this->entityManager->wrapInTransaction(function () use ($message, $messageId, &$storageNames): void {
            $locked = $this->lock($message);

            if (!$locked instanceof OutgoingMessage) {
                return;
            }

            $locked->confirm($messageId, $this->clock->now());

            foreach ($this->fileRepository->findOfMessage($locked) as $file) {
                $storageNames[] = $file->getStorageName();
                $this->entityManager->remove($file);
            }
        });
        $this->storage->delete($storageNames);
        $this->editor->recordActivity($message->getUser(), $message->getTicket()->getType(), $message->getTicket()->getOdooId());
    }

    /**
     * The protection against duplicates relies on Odoo keeping the Message-Id. An update of Odoo could change that.
     */
    private function checkMessageKey(OdooClient $client, OutgoingMessage $message): void
    {
        try {
            $messageId = $this->messageWriter->find($client, $message->getTicket()->getType(), $message->getTicket()->getOdooId(), $message->getMessageKey());

            if ($messageId !== $message->getOdooMessageId()) {
                $this->logger->error('Odoo does not find a posted message by its Message-Id. After a lost answer messages could be posted twice.', ['message' => $message->getOdooMessageId()]);
            }
        } catch (OdooException $exception) {
            $this->logger->warning('The Message-Id of a posted message could not be checked.', ['exception' => $exception]);
        }
    }

    /**
     * The time until the message counts as unclear starts with every call that writes, together the calls can take longer.
     */
    private function restartTime(OutgoingMessage $message, \DateTimeImmutable $startedAt): \DateTimeImmutable
    {
        $now = $this->getTime();

        // A later attempt took over.
        return $this->whilePosting($message, $startedAt, static fn (OutgoingMessage $message) => $message->startPosting($now)) ? $now : throw $this->createRunningException($message);
    }

    /**
     * Changes the message if it still belongs to this attempt. A later one has another start time.
     *
     * @param \Closure(OutgoingMessage): void $change
     */
    private function whilePosting(OutgoingMessage $message, \DateTimeImmutable $startedAt, \Closure $change): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($message, $startedAt, $change): bool {
            $locked = $this->lock($message);

            if (!$locked instanceof OutgoingMessage || !$locked->isInPosting($startedAt)) {
                return false;
            }

            $change($locked);

            return true;
        });
    }

    private function lock(OutgoingMessage $message): ?OutgoingMessage
    {
        return $this->getRepository($message->getKind())->lockOneOfUser($message->getUser(), (int) $message->getId());
    }

    private function getRepository(MessageKind $kind): OutgoingMessageRepository
    {
        return match ($kind) {
            MessageKind::Note => $this->noteRepository,
            MessageKind::CustomerMessage => $this->customerMessageRepository,
        };
    }

    private function createRunningException(OutgoingMessage $message): ApiProblemException
    {
        return $this->createException($message, Response::HTTP_CONFLICT, 'may_be_posting', \sprintf('Odoo may still be working on the %s.', $message->getKind()->value));
    }

    private function createException(OutgoingMessage $message, int $status, string $code, string $detail, ?\Throwable $previous = null): ApiProblemException
    {
        return new ApiProblemException($status, $message->getKind()->value.'_'.$code, $detail, $previous);
    }

    /**
     * The database stores whole seconds.
     */
    private function getTime(): \DateTimeImmutable
    {
        return $this->clock->now()->setMicrosecond(0);
    }
}
