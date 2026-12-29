<?php

declare(strict_types=1);

namespace App\Service\Ticket\File;

use App\Dto\Ticket\FileTransferResult;
use App\Dto\Ticket\WaitingFile;
use App\Entity\Ticket;
use App\Entity\TicketFile;
use App\Entity\User;
use App\Enum\TicketFileState;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRejectedException;
use App\Exception\Odoo\OdooUnauthorizedException;
use App\Repository\TicketFileRepository;
use App\Repository\TicketRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooClient;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the waiting files of a ticket to Odoo, at most once.
 *
 * Odoo gets the files first and connects them with the ticket in a second call, the internal note. Only this one decides
 * whether they arrived. If its answer gets lost, the next transfer asks Odoo where the files are.
 */
final readonly class TicketFileTransfer
{
    public function __construct(
        private OdooAccount $odooAccount,
        private OdooFileWriter $writer,
        private TicketFileStorage $storage,
        private TicketFileRepository $fileRepository,
        private TicketRepository $ticketRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ApiProblemException if another transfer may be running or Odoo refuses the note
     * @throws OdooException
     */
    public function transfer(User $user, TicketType $type, int $odooId): FileTransferResult
    {
        $ticket = $this->ticketRepository->findByOdooId($type, $odooId);
        $files = $ticket instanceof Ticket ? $this->fileRepository->findOfTicket($user, $ticket) : [];

        if (!$ticket instanceof Ticket || [] === $files) {
            return new FileTransferResult([], null);
        }

        $problem = $this->findRunningTransfer($files);

        if ($problem instanceof ApiProblemException) {
            throw $problem;
        }

        $client = $this->odooAccount->createClient($user);
        $sentIds = $this->getAttachmentIds($files);
        // Before the files are locked for this transfer: if it fails, unclear files stay unclear.
        $locations = [] === $sentIds ? [] : $this->writer->locate($client, $type, $odooId, $sentIds);
        $startedAt = $this->start($user, $ticket, $sentIds, $locations);
        $refusal = null;

        try {
            $refusal = $this->upload($client, $user, $ticket, $startedAt);
            $startedAt = $this->restartTime($user, $ticket, $startedAt);
        } catch (\Throwable $exception) {
            $this->stop($user, $ticket, $startedAt);

            throw $exception;
        }

        $this->post($client, $user, $ticket, $startedAt);

        return new FileTransferResult(
            array_map(fn (TicketFile $file): WaitingFile => WaitingFile::fromFile($file, $this->clock->now()), $this->fileRepository->findOfTicket($user, $ticket)),
            $refusal,
        );
    }

    /**
     * Forgets the files that arrived before and reserves the others for this transfer.
     *
     * @param list<int>        $sentIds   attachments Odoo was asked for
     * @param array<int, bool> $locations its answer
     *
     * @return \DateTimeImmutable the start time, which identifies this transfer
     */
    private function start(User $user, Ticket $ticket, array $sentIds, array $locations): \DateTimeImmutable
    {
        $startedAt = $this->getTime();
        $arrived = [];
        $problem = $this->entityManager->wrapInTransaction(function () use ($user, $ticket, $sentIds, $locations, $startedAt, &$arrived): ?ApiProblemException {
            $files = $this->fileRepository->lockOfTicket($user, $ticket);
            $problem = $this->findRunningTransfer($files);

            if ($problem instanceof ApiProblemException) {
                return $problem;
            }

            foreach ($files as $file) {
                $attachmentId = $file->getOdooAttachmentId();

                if (null !== $attachmentId && true === ($locations[$attachmentId] ?? false)) {
                    $arrived[] = $file->getStorageName();
                    $this->entityManager->remove($file);

                    continue;
                }

                // Odoo has cleaned it up in the meantime.
                if (\in_array($attachmentId, $sentIds, true) && !isset($locations[$attachmentId])) {
                    $file->setOdooAttachmentId(null);
                }

                $file->startTransfer($startedAt);
            }

            return null;
        });

        if ($problem instanceof ApiProblemException) {
            throw $problem;
        }

        $this->storage->delete($arrived);

        return $startedAt;
    }

    /**
     * @param \DateTimeImmutable $startedAt changes with every call that writes to Odoo
     *
     * @return string|null why a file was refused
     */
    private function upload(OdooClient $client, User $user, Ticket $ticket, \DateTimeImmutable &$startedAt): ?string
    {
        $refusal = null;

        foreach ($this->fileRepository->findOfTicket($user, $ticket) as $file) {
            if (!$file->isInTransfer($startedAt) || null !== $file->getOdooAttachmentId()) {
                continue;
            }

            $content = $this->storage->read($file->getStorageName());

            if (null === $content) {
                $refusal ??= \sprintf('%s: The local copy is missing, add the file again.', $file->getName());
                $this->whileTransfer($user, $ticket, $startedAt, static fn (TicketFile $file) => $file->stopTransfer(), $file);

                continue;
            }

            $startedAt = $this->restartTime($user, $ticket, $startedAt);

            try {
                $attachmentId = $this->writer->create($client, $file->getName(), $file->getMimeType(), $content);
                $this->whileTransfer($user, $ticket, $startedAt, static fn (TicketFile $file) => $file->setOdooAttachmentId($attachmentId), $file);
            } catch (OdooRejectedException $exception) {
                $refusal ??= \sprintf('%s: %s', $file->getName(), $exception->reason);
                $this->whileTransfer($user, $ticket, $startedAt, static fn (TicketFile $file) => $file->stopTransfer(), $file);
            }
        }

        return $refusal;
    }

    /**
     * Posts the note for the files Odoo accepted and forgets them.
     */
    private function post(OdooClient $client, User $user, Ticket $ticket, \DateTimeImmutable $startedAt): void
    {
        $files = array_values(array_filter($this->fileRepository->findOfTicket($user, $ticket), static fn (TicketFile $file): bool => $file->isInTransfer($startedAt)));

        if ([] === $files) {
            return;
        }

        try {
            $this->writer->postNote($client, $ticket->getType(), $ticket->getOdooId(), $this->getAttachmentIds($files));
        } catch (OdooRejectedException $exception) {
            $this->stop($user, $ticket, $startedAt);

            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'files_rejected', $exception->reason, $exception);
        } catch (OdooUnauthorizedException $exception) {
            $this->stop($user, $ticket, $startedAt);

            throw $exception;
        } catch (\Throwable $exception) {
            $this->whileTransfer($user, $ticket, $startedAt, static fn (TicketFile $file) => $file->markUnclear());

            throw new ApiProblemException(Response::HTTP_BAD_GATEWAY, 'transfer_unclear', 'Odoo did not confirm whether the files arrived.', $exception);
        }

        $storageNames = array_map(static fn (TicketFile $file): string => $file->getStorageName(), $files);
        $this->whileTransfer($user, $ticket, $startedAt, $this->entityManager->remove(...));
        $this->storage->delete($storageNames);
    }

    private function stop(User $user, Ticket $ticket, \DateTimeImmutable $startedAt): void
    {
        $this->whileTransfer($user, $ticket, $startedAt, static fn (TicketFile $file) => $file->stopTransfer());
    }

    /**
     * The time until files count as unclear starts with every call that writes, together the calls can take longer.
     */
    private function restartTime(User $user, Ticket $ticket, \DateTimeImmutable $startedAt): \DateTimeImmutable
    {
        $now = $this->getTime();
        $this->whileTransfer($user, $ticket, $startedAt, static fn (TicketFile $file) => $file->startTransfer($now));

        return $now;
    }

    /**
     * Changes the files that still belong to this transfer. A later one has another start time.
     *
     * @param \Closure(TicketFile): void $change
     * @param TicketFile|null            $only   changes just this file
     */
    private function whileTransfer(User $user, Ticket $ticket, \DateTimeImmutable $startedAt, \Closure $change, ?TicketFile $only = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($user, $ticket, $startedAt, $change, $only): void {
            foreach ($this->fileRepository->lockOfTicket($user, $ticket) as $file) {
                if ($file->isInTransfer($startedAt) && (!$only instanceof TicketFile || $only->getId() === $file->getId())) {
                    $change($file);
                }
            }
        });
    }

    /**
     * @param list<TicketFile> $files
     */
    private function findRunningTransfer(array $files): ?ApiProblemException
    {
        $now = $this->clock->now();

        foreach ($files as $file) {
            $state = $file->getState($now);

            if (TicketFileState::Transferring === $state || TicketFileState::Unclear === $state && $now < $file->getTransferEndsAt()) {
                return new ApiProblemException(Response::HTTP_CONFLICT, 'transfer_may_be_running', 'Odoo may still be receiving the files.');
            }
        }

        return null;
    }

    /**
     * @param list<TicketFile> $files
     *
     * @return list<int>
     */
    private function getAttachmentIds(array $files): array
    {
        return array_values(array_filter(array_map(static fn (TicketFile $file): ?int => $file->getOdooAttachmentId(), $files), \is_int(...)));
    }

    /**
     * The database stores whole seconds.
     */
    private function getTime(): \DateTimeImmutable
    {
        return $this->clock->now()->setMicrosecond(0);
    }
}
