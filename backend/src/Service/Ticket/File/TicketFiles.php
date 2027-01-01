<?php

declare(strict_types=1);

namespace App\Service\Ticket\File;

use App\Dto\Ticket\WaitingFile;
use App\Entity\CustomerMessage;
use App\Entity\FileUpload;
use App\Entity\OutgoingMessage;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\TicketFile;
use App\Entity\TicketNote;
use App\Entity\User;
use App\Enum\MessageKind;
use App\Enum\OutgoingState;
use App\Enum\TicketDraftState;
use App\Enum\TicketFileState;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Repository\CustomerMessageRepository;
use App\Repository\OutgoingMessageRepository;
use App\Repository\TicketEntryRepository;
use App\Repository\TicketFileRepository;
use App\Repository\TicketNoteRepository;
use App\Repository\TicketRepository;
use App\Service\Ticket\TicketDraftLock;
use App\Service\Ticket\TicketDrafts;
use App\Service\Ticket\TicketEditor;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * The files of a user that are not in Odoo yet.
 */
final readonly class TicketFiles
{
    public const int MAX_FILES = 10;

    public function __construct(
        private TicketDrafts $drafts,
        private TicketDraftLock $draftLock,
        private TicketFileChecker $checker,
        private TicketFileStorage $storage,
        private TicketFileRepository $fileRepository,
        private TicketEntryRepository $entryRepository,
        private TicketNoteRepository $noteRepository,
        private CustomerMessageRepository $customerMessageRepository,
        private TicketEditor $editor,
        private TicketRepository $ticketRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ApiProblemException if the file is refused or the draft is locked
     */
    public function addToDraft(User $user, int $draftId, ?UploadedFile $upload): WaitingFile
    {
        $draft = $this->drafts->get($user, $draftId);
        $file = $this->store($upload, fn (UploadedFile $upload, string $mimeType, int $size, string $storageName): TicketFile|ApiProblemException => $this->draftLock->run(
            $draft,
            function (TicketDraft $draft) use ($user, $upload, $mimeType, $size, $storageName): TicketFile|ApiProblemException {
                if (TicketDraftState::Open !== $draft->getState($this->clock->now())) {
                    return new ApiProblemException(Response::HTTP_CONFLICT, 'draft_locked', 'The draft cannot be changed, its ticket is being created or exists already.');
                }

                if (\count($this->fileRepository->findOfDraft($draft)) >= self::MAX_FILES) {
                    return $this->createTooManyException();
                }

                $draft->recordActivity($this->clock->now());

                return $this->persist($user, $draft, null, $upload, $mimeType, $size, $storageName);
            },
        ));

        return WaitingFile::fromFile($file, $this->clock->now());
    }

    /**
     * @throws ApiProblemException if the file is refused or the ticket is not in the list
     */
    public function addToTicket(User $user, TicketType $type, int $odooId, ?UploadedFile $upload): WaitingFile
    {
        $entry = $this->entryRepository->findOneOfUser($user, $type, $odooId)
            ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'ticket_not_in_list', 'The ticket is not in your list.');

        $file = $this->store($upload, fn (UploadedFile $upload, string $mimeType, int $size, string $storageName): TicketFile|ApiProblemException => $this->entityManager->wrapInTransaction(
            function () use ($user, $entry, $upload, $mimeType, $size, $storageName): TicketFile|ApiProblemException {
                $this->entityManager->refresh($entry, LockMode::PESSIMISTIC_WRITE);

                if ($entry->isArchived()) {
                    return new ApiProblemException(Response::HTTP_CONFLICT, 'ticket_archived', 'The ticket is in the archive.');
                }

                if (\count($this->fileRepository->findOfTicket($user, $entry->getTicket())) >= self::MAX_FILES) {
                    return $this->createTooManyException();
                }

                $entry->recordActivity($this->clock->now());

                return $this->persist($user, null, $entry->getTicket(), $upload, $mimeType, $size, $storageName);
            },
        ));

        return WaitingFile::fromFile($file, $this->clock->now());
    }

    /**
     * @throws ApiProblemException if the file is refused, or the note or its ticket cannot be changed
     */
    public function addToNote(User $user, int $id, ?UploadedFile $upload): WaitingFile
    {
        return $this->addToMessage($user, $this->noteRepository->findOneOfUser($user, $id) ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'note_not_found', 'There is no such note.'), $upload);
    }

    /**
     * @throws ApiProblemException if the file is refused, or the message or its ticket cannot be changed
     */
    public function addToCustomerMessage(User $user, int $id, ?UploadedFile $upload): WaitingFile
    {
        return $this->addToMessage($user, $this->customerMessageRepository->findOneOfUser($user, $id) ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'message_not_found', 'There is no such message.'), $upload);
    }

    /**
     * The file belongs to nothing until a note takes it over.
     *
     * @throws ApiProblemException if the file is refused
     */
    public function addToUpload(FileUpload $fileUpload, ?UploadedFile $upload): TicketFile
    {
        return $this->store($upload, fn (UploadedFile $upload, string $mimeType, int $size, string $storageName): TicketFile => $this->entityManager->wrapInTransaction(
            function () use ($fileUpload, $upload, $mimeType, $size, $storageName): TicketFile {
                $file = $this->persist($fileUpload->getUser(), null, null, $upload, $mimeType, $size, $storageName);
                $file->setUpload($fileUpload);

                return $file;
            },
        ));
    }

    /**
     * Also for a ticket that is no longer in the list, its files would be lost otherwise.
     *
     * @return list<WaitingFile>
     */
    public function findOfTicket(User $user, TicketType $type, int $odooId): array
    {
        $ticket = $this->ticketRepository->findByOdooId($type, $odooId);

        if (!$ticket instanceof Ticket) {
            return [];
        }

        return array_map(fn (TicketFile $file): WaitingFile => WaitingFile::fromFile($file, $this->clock->now()), $this->fileRepository->findOfTicket($user, $ticket));
    }

    /**
     * @throws ApiProblemException if the file is unknown or on its way to Odoo
     */
    public function remove(User $user, int $id): void
    {
        $result = $this->entityManager->wrapInTransaction(function () use ($user, $id): string|ApiProblemException {
            // Before the file, in the same order as while the message is posted.
            $message = $this->fileRepository->findOneBy(['user' => $user, 'id' => $id])?->getMessage();
            $message = $message instanceof OutgoingMessage ? $this->getRepository($message)->lockOneOfUser($user, (int) $message->getId()) : null;
            $file = $this->fileRepository->lockOneOfUser($user, $id);

            if (!$file instanceof TicketFile) {
                return new ApiProblemException(Response::HTTP_NOT_FOUND, 'file_not_found', 'There is no such file.');
            }

            if (TicketFileState::Waiting !== $file->getState($this->clock->now()) || $message instanceof OutgoingMessage && OutgoingState::Waiting !== $message->getState($this->clock->now())) {
                return new ApiProblemException(Response::HTTP_CONFLICT, 'file_locked', 'The file may already be in Odoo.');
            }

            $this->entityManager->remove($file);

            return $file->getStorageName();
        });

        if ($result instanceof ApiProblemException) {
            throw $result;
        }

        $this->storage->delete([$result]);
    }

    private function addToMessage(User $user, OutgoingMessage $message, ?UploadedFile $upload): WaitingFile
    {
        $kind = $message->getKind()->value;
        $this->editor->getEditableEntry($user, $message->getTicket()->getType(), $message->getTicket()->getOdooId());

        $file = $this->store($upload, fn (UploadedFile $upload, string $mimeType, int $size, string $storageName): TicketFile|ApiProblemException => $this->entityManager->wrapInTransaction(
            function () use ($user, $message, $kind, $upload, $mimeType, $size, $storageName): TicketFile|ApiProblemException {
                $locked = $this->getRepository($message)->lockOneOfUser($user, (int) $message->getId());

                if (!$locked instanceof OutgoingMessage) {
                    return new ApiProblemException(Response::HTTP_NOT_FOUND, $kind.'_not_found', \sprintf('There is no such %s.', $kind));
                }

                if (OutgoingState::Waiting !== $locked->getState($this->clock->now())) {
                    return new ApiProblemException(Response::HTTP_CONFLICT, $kind.'_locked', \sprintf('The %s may already be in Odoo.', $kind));
                }

                if (\count($this->fileRepository->findOfMessage($locked)) >= self::MAX_FILES) {
                    return $this->createTooManyException();
                }

                return $this->persist($user, null, null, $upload, $mimeType, $size, $storageName, $locked);
            },
        ));

        return WaitingFile::fromFile($file, $this->clock->now());
    }

    private function getRepository(OutgoingMessage $message): OutgoingMessageRepository
    {
        return match ($message->getKind()) {
            MessageKind::Note => $this->noteRepository,
            MessageKind::CustomerMessage => $this->customerMessageRepository,
        };
    }

    /**
     * Keeps the local copy only if the file is saved. An exception within the transaction would close the entity
     * manager, so the action returns it.
     *
     * @param \Closure(UploadedFile, string, int, string): (TicketFile|ApiProblemException) $save gets the MIME type, size and name of the local copy
     */
    private function store(?UploadedFile $upload, \Closure $save): TicketFile
    {
        $mimeType = $this->checker->check($upload);
        \assert($upload instanceof UploadedFile);
        $size = (int) $upload->getSize();
        $storageName = $this->storage->store($upload);
        $result = null;

        try {
            $result = $save($upload, $mimeType, $size, $storageName);
        } finally {
            if (!$result instanceof TicketFile) {
                $this->storage->delete([$storageName]);
            }
        }

        return $result instanceof TicketFile ? $result : throw $result;
    }

    private function persist(User $user, ?TicketDraft $draft, ?Ticket $ticket, UploadedFile $upload, string $mimeType, int $size, string $storageName, ?OutgoingMessage $message = null): TicketFile
    {
        $file = new TicketFile($user, $draft, $ticket, $this->cleanName($upload->getClientOriginalName()), $mimeType, $size, $storageName, $this->clock->now(), $message instanceof TicketNote ? $message : null, $message instanceof CustomerMessage ? $message : null);
        $this->entityManager->persist($file);

        return $file;
    }

    /**
     * Without control characters. A long name keeps its end with the extension.
     */
    private function cleanName(string $name): string
    {
        return mb_substr((string) preg_replace('~\p{C}+~u', '', mb_scrub($name)), -TicketFile::NAME_LENGTH);
    }

    private function createTooManyException(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_CONFLICT, 'too_many_files', \sprintf('%d files can wait at most.', self::MAX_FILES));
    }
}
