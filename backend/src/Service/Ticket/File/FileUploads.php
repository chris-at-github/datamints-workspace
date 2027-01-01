<?php

declare(strict_types=1);

namespace App\Service\Ticket\File;

use App\Dto\Ticket\PreparedUpload;
use App\Dto\Ticket\ReceivedUpload;
use App\Entity\CustomerMessage;
use App\Entity\FileUpload;
use App\Entity\OutgoingMessage;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\TicketEntry;
use App\Entity\TicketFile;
use App\Entity\TicketNote;
use App\Entity\User;
use App\Exception\ApiProblemException;
use App\Repository\FileUploadRepository;
use App\Repository\TicketEntryRepository;
use App\Repository\TicketFileRepository;
use App\Service\Ticket\Claude\ClaudeDrafts;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Takes files from Claude Code, which cannot send them through MCP. It gets an address that works once and for a short
 * time, so the token of the user does not appear in a command.
 */
final readonly class FileUploads
{
    public const string PATH_PLACEHOLDER = 'PATH';

    public function __construct(
        private FileUploadRepository $uploadRepository,
        private TicketFileRepository $fileRepository,
        private TicketEntryRepository $entryRepository,
        private ClaudeDrafts $drafts,
        private TicketFiles $files,
        private TicketFileStorage $storage,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        #[Autowire(env: 'FRONTEND_URL')]
        private string $frontendUrl,
    ) {
    }

    /**
     * @param TicketDraft|CustomerMessage|Ticket $owner the draft or message that gets the file, or the ticket of a later note
     */
    public function prepare(User $user, TicketDraft|CustomerMessage|Ticket $owner): PreparedUpload
    {
        $this->deleteExpired();
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $upload = new FileUpload($user, $owner instanceof TicketDraft ? $owner : null, $owner instanceof Ticket ? $owner : null, $owner instanceof CustomerMessage ? $owner : null, $this->hash($token), $this->clock->now());
        $this->entityManager->persist($upload);
        $this->entityManager->flush();

        // The inner quotes are for curl, so a path may have commas and semicolons.
        $command = \sprintf("curl --silent --show-error --form 'file=@\"%s\"' '%s/api/file-uploads/%s'", self::PATH_PLACEHOLDER, rtrim($this->frontendUrl, '/'), $token);

        return new PreparedUpload((int) $upload->getId(), $command, $upload->getExpiresAt());
    }

    /**
     * @throws ApiProblemException if the address does not work anymore or the file is refused
     */
    public function receive(#[\SensitiveParameter] string $token, ?UploadedFile $file): ReceivedUpload
    {
        $this->deleteExpired();
        $upload = $this->claim($this->hash($token));
        $isStored = false;

        try {
            $received = $this->store($upload, $file);
            $isStored = true;

            return $received;
        } finally {
            if (!$isStored) {
                // Claude can correct the file.
                $upload->reopen();
                $this->entityManager->flush();
            }
        }
    }

    /**
     * Gives the files to a note. Call it within a transaction, an exception would close the entity manager.
     *
     * @param list<int> $ids of the uploads
     */
    public function moveToNote(User $user, TicketNote $note, array $ids): ?ApiProblemException
    {
        $uploads = $this->uploadRepository->lockOfUser($user, $ids);
        $files = [];

        foreach ($ids as $id) {
            $upload = array_find($uploads, static fn (FileUpload $upload): bool => $upload->getId() === $id);
            $file = $upload?->getTicket() === $note->getTicket() ? $this->fileRepository->findOneOfUpload($upload) : null;

            if (!$file instanceof TicketFile || $file->getMessage() instanceof OutgoingMessage) {
                return new ApiProblemException(Response::HTTP_NOT_FOUND, 'upload_not_found', \sprintf('There is no file for upload %d. It did not arrive, waited too long or belongs to another ticket or note.', $id));
            }

            $files[] = $file;
        }

        foreach ($files as $file) {
            $file->setNote($note);
        }

        return null;
    }

    /**
     * There is no scheduler, so this runs when an address is needed or the ticket list is opened.
     */
    public function deleteExpired(): void
    {
        $storageNames = $this->entityManager->wrapInTransaction(function (): array {
            $storageNames = [];

            foreach ($this->uploadRepository->lockExpired($this->clock->now()) as $upload) {
                $file = $this->fileRepository->findOneOfUpload($upload);
                $file?->setUpload(null);
                $this->entityManager->remove($upload);

                // The file of a note stays until the note is posted.
                if ($file instanceof TicketFile && !$file->getMessage() instanceof OutgoingMessage) {
                    $this->entityManager->remove($file);
                    $storageNames[] = $file->getStorageName();
                }
            }

            return $storageNames;
        });
        $this->storage->delete($storageNames);
    }

    /**
     * Two requests at once would both find a free address. So the second one waits for the first here.
     */
    private function claim(string $hash): FileUpload
    {
        $result = $this->entityManager->wrapInTransaction(function () use ($hash): FileUpload|ApiProblemException {
            $upload = $this->uploadRepository->lockByHash($hash);

            if (!$upload instanceof FileUpload) {
                return new ApiProblemException(Response::HTTP_NOT_FOUND, 'upload_not_found', 'This address does not work anymore. Get a new one with prepare_upload.');
            }

            if ($upload->isUsed()) {
                return new ApiProblemException(Response::HTTP_CONFLICT, 'upload_used', \sprintf('Upload %d already has a file. Get a new address for another one.', $upload->getId()));
            }

            $upload->use($this->clock->now());

            return $upload;
        });

        return $result instanceof ApiProblemException ? throw $result : $result;
    }

    /**
     * What was allowed when the address was issued may have ended since.
     */
    private function store(FileUpload $upload, ?UploadedFile $file): ReceivedUpload
    {
        $user = $upload->getUser();
        $id = (int) $upload->getId();

        if ($upload->getDraft() instanceof TicketDraft) {
            $stored = $this->files->addToDraft($user, (int) $this->drafts->get($user, (int) $upload->getDraft()->getId())->getId(), $file);

            return new ReceivedUpload($id, $stored->name, $stored->size);
        }

        $message = $upload->getCustomerMessage();
        $ticket = $message?->getTicket() ?? $upload->getTicket() ?? throw new \LogicException('An upload has a draft, a message or a ticket.');
        $entry = $this->entryRepository->findOneOfUser($user, $ticket->getType(), $ticket->getOdooId());

        if (!$entry instanceof TicketEntry || !$entry->isReleased()) {
            throw new ApiProblemException(Response::HTTP_FORBIDDEN, 'ticket_not_released', 'The user has ended the release of the ticket.');
        }

        if ($message instanceof CustomerMessage) {
            $stored = $this->files->addToCustomerMessage($user, (int) $message->getId(), $file);

            return new ReceivedUpload($id, $stored->name, $stored->size);
        }

        $stored = $this->files->addToUpload($upload, $file);

        return new ReceivedUpload($id, $stored->getName(), $stored->getSize());
    }

    /**
     * A fast hash is enough, the token is a long random value nobody can guess.
     */
    private function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
