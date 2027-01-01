<?php

declare(strict_types=1);

namespace App\Service\Ticket\Note;

use App\Dto\Ticket\UnpostedNote;
use App\Dto\Ticket\WaitingFile;
use App\Entity\Ticket;
use App\Entity\TicketFile;
use App\Entity\TicketNote;
use App\Entity\User;
use App\Enum\OutgoingState;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Repository\TicketFileRepository;
use App\Repository\TicketNoteRepository;
use App\Repository\TicketRepository;
use App\Service\Ticket\File\TicketFileStorage;
use App\Service\Ticket\TicketEditor;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The internal notes of a user that are not in Odoo yet.
 */
final readonly class TicketNotes
{
    public function __construct(
        private TicketEditor $editor,
        private TicketFileStorage $storage,
        private TicketNoteRepository $noteRepository,
        private TicketFileRepository $fileRepository,
        private TicketRepository $ticketRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Also for a ticket that is no longer in the list, its notes would be lost otherwise.
     *
     * @return list<UnpostedNote>
     */
    public function findOfTicket(User $user, TicketType $type, int $odooId): array
    {
        $ticket = $this->ticketRepository->findByOdooId($type, $odooId);
        $now = $this->clock->now();

        return $ticket instanceof Ticket ? array_map(fn (TicketNote $note): UnpostedNote => new UnpostedNote(
            (int) $note->getId(),
            $note->getText(),
            $note->getState($now),
            $note->getCreatedAt(),
            array_map(static fn (TicketFile $file): WaitingFile => WaitingFile::fromFile($file, $now), $this->fileRepository->findOfMessage($note)),
            $note->isWrittenByClaude(),
        ), $this->noteRepository->findUnposted($user, $ticket)) : [];
    }

    /**
     * @return int the id of the note, which is not posted yet
     *
     * @throws ApiProblemException if the ticket is not in the list, or archived
     */
    public function create(User $user, TicketType $type, int $odooId, string $text): int
    {
        $ticket = $this->editor->getEditableEntry($user, $type, $odooId)->getTicket();
        $note = new TicketNote($user, $ticket, trim($text), \sprintf('<%s.note@datamints-workspace>', bin2hex(random_bytes(16))), $this->clock->now());
        $this->entityManager->persist($note);
        $this->entityManager->flush();

        return (int) $note->getId();
    }

    /**
     * @throws ApiProblemException if the note or its ticket cannot be changed
     */
    public function changeText(User $user, int $id, string $text): void
    {
        $note = $this->get($user, $id);
        $this->editor->getEditableEntry($user, $note->getTicket()->getType(), $note->getTicket()->getOdooId());
        $this->change($user, $id, static fn (TicketNote $note) => $note->changeText(trim($text)));
    }

    /**
     * @param bool $keepsFiles for the next note of Claude
     *
     * @throws ApiProblemException if the note is unknown or may be in Odoo
     */
    public function discard(User $user, int $id, bool $keepsFiles = false): void
    {
        $storageNames = [];
        $this->change($user, $id, function (TicketNote $note) use ($keepsFiles, &$storageNames): void {
            foreach ($this->fileRepository->findOfMessage($note) as $file) {
                if ($keepsFiles) {
                    $file->setNote(null);

                    continue;
                }

                $storageNames[] = $file->getStorageName();
                $this->entityManager->remove($file);
            }

            $this->entityManager->remove($note);
        });
        $this->storage->delete($storageNames);
    }

    /**
     * @throws ApiProblemException if the note is unknown
     */
    public function get(User $user, int $id): TicketNote
    {
        return $this->noteRepository->findOneOfUser($user, $id) ?? throw $this->createNotFoundException();
    }

    /**
     * Changes a note that is certainly not in Odoo.
     *
     * @param \Closure(TicketNote): void $change
     */
    private function change(User $user, int $id, \Closure $change): void
    {
        // An exception within the transaction would close the entity manager.
        $problem = $this->entityManager->wrapInTransaction(function () use ($user, $id, $change): ?ApiProblemException {
            $note = $this->noteRepository->lockOneOfUser($user, $id);

            if (!$note instanceof TicketNote) {
                return $this->createNotFoundException();
            }

            if (OutgoingState::Waiting !== $note->getState($this->clock->now())) {
                return new ApiProblemException(Response::HTTP_CONFLICT, 'note_locked', 'The note may already be in Odoo.');
            }

            $change($note);

            return null;
        });

        if ($problem instanceof ApiProblemException) {
            throw $problem;
        }
    }

    private function createNotFoundException(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_NOT_FOUND, 'note_not_found', 'There is no such note.');
    }
}
