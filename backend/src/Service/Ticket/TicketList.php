<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooTicket;
use App\Dto\Ticket\ListedDraft;
use App\Dto\Ticket\ListedTicket;
use App\Dto\Ticket\TicketListView;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\OutgoingState;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\CustomerMessageRepository;
use App\Repository\TicketDraftRepository;
use App\Repository\TicketEntryRepository;
use App\Repository\TicketFileRepository;
use App\Repository\TicketNoteRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\File\FileUploads;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The personal ticket list of a user.
 */
final readonly class TicketList
{
    public function __construct(
        private OdooAccount $odooAccount,
        private OdooConfiguration $configuration,
        private OdooTicketReader $ticketReader,
        private TicketStore $ticketStore,
        private TicketArchiver $archiver,
        private FileUploads $uploads,
        private TicketReleases $releases,
        private TicketEntryRepository $entryRepository,
        private TicketDraftRepository $draftRepository,
        private TicketFileRepository $fileRepository,
        private TicketNoteRepository $noteRepository,
        private CustomerMessageRepository $messageRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Archives inactive tickets, then refreshes the others from Odoo and falls back to the last known values.
     */
    public function getView(User $user, bool $archived): TicketListView
    {
        $this->archiver->archiveInactive($user);
        $this->uploads->deleteExpired();
        $entries = $this->entryRepository->findOfUser($user, $archived);
        $tickets = array_map(static fn (TicketEntry $entry): Ticket => $entry->getTicket(), $entries);
        $refreshError = null;

        try {
            $available = new TicketKeys($this->refresh($user, $tickets));
        } catch (OdooException $exception) {
            $this->logger->warning('The ticket list could not be refreshed from Odoo.', ['exception' => $exception]);
            $refreshError = ApiProblemException::fromOdoo($exception)->problemCode;
            $available = new TicketKeys($tickets);
        }

        $idsWithFiles = $this->fileRepository->findTicketIdsOfUser($user);
        $idsWithNotes = $this->noteRepository->findTicketIdsWithUnposted($user);
        $messageStates = [];

        foreach ($this->messageRepository->findUnpostedOfUser($user) as $message) {
            $messageStates[(int) $message->getTicket()->getId()] = $message->getState($this->clock->now());
        }

        return new TicketListView(
            array_map(fn (TicketEntry $entry): ListedTicket => $this->toListedTicket($entry, $available, $idsWithFiles, $idsWithNotes, $messageStates), $entries),
            array_map(fn (TicketDraft $draft): ListedDraft => ListedDraft::fromDraft($draft, $this->clock->now()), $this->draftRepository->findOfUser($user, $archived)),
            $refreshError,
        );
    }

    /**
     * Adds a ticket or restores it from the archive. Without a release an existing one stays.
     *
     * @throws ApiProblemException if the ticket does not exist or the user may not read it
     * @throws OdooException
     */
    public function add(User $user, TicketType $type, int $odooId, bool $released): void
    {
        $entry = $this->entryRepository->findOneOfUser($user, $type, $odooId);

        if ($entry instanceof TicketEntry) {
            $entry->restore($this->clock->now());
        } else {
            $entry = $this->addOdooTicket($user, $this->ticketReader->get($this->odooAccount->createClient($user), $type, $odooId));
        }

        if ($released) {
            $this->releases->release($entry);
        }

        $this->entityManager->flush();
    }

    /**
     * Adds a ticket that was just read from Odoo.
     */
    public function addOdooTicket(User $user, OdooTicket $odooTicket): TicketEntry
    {
        $ticket = $this->ticketStore->saveTicket($odooTicket);
        $entry = $this->entryRepository->findOneOfUser($user, $odooTicket->type, $odooTicket->odooId);

        if (!$entry instanceof TicketEntry) {
            $entry = new TicketEntry($user, $ticket, $this->clock->now());
            $this->entityManager->persist($entry);
        }

        $this->entityManager->flush();

        return $entry;
    }

    /**
     * @throws ApiProblemException if the ticket is not in the list
     */
    public function setArchived(User $user, TicketType $type, int $odooId, bool $archived): void
    {
        $entry = $this->entryRepository->findOneOfUser($user, $type, $odooId)
            ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'ticket_not_in_list', 'The ticket is not in your list.');

        if ($archived) {
            $entry->archive($this->clock->now());
        } else {
            $entry->restore($this->clock->now());
        }

        $this->entityManager->flush();
    }

    /**
     * A ticket that is only read regularly stays in the list, too. Looking into the archive restores nothing.
     */
    public function recordVisit(User $user, TicketType $type, int $odooId): void
    {
        $entry = $this->entryRepository->findOneOfUser($user, $type, $odooId);

        if ($entry instanceof TicketEntry && !$entry->isArchived()) {
            $entry->recordActivity($this->clock->now());
            $this->entityManager->flush();
        }
    }

    public function remove(User $user, TicketType $type, int $odooId): void
    {
        $entry = $this->entryRepository->findOneOfUser($user, $type, $odooId);

        if ($entry instanceof TicketEntry) {
            $this->entityManager->remove($entry);
            $this->entityManager->flush();
        }
    }

    /**
     * @param list<int>                 $idsWithFiles
     * @param list<int>                 $idsWithNotes
     * @param array<int, OutgoingState> $messageStates by the id of the ticket
     */
    private function toListedTicket(TicketEntry $entry, TicketKeys $available, array $idsWithFiles, array $idsWithNotes, array $messageStates): ListedTicket
    {
        $id = $entry->getTicket()->getId();
        $type = $entry->getTicket()->getType();
        $odooId = $entry->getTicket()->getOdooId();

        return ListedTicket::fromEntry(
            $entry,
            $this->configuration->getRecordUrl($type->getModel(), $odooId),
            $available->has($type, $odooId),
            \in_array($id, $idsWithFiles, true),
            \in_array($id, $idsWithNotes, true),
            $messageStates[$id] ?? null,
        );
    }

    /**
     * @param list<Ticket> $tickets
     *
     * @return list<Ticket> the tickets Odoo returned
     *
     * @throws OdooException
     */
    private function refresh(User $user, array $tickets): array
    {
        if ([] === $tickets) {
            return [];
        }

        $client = $this->odooAccount->createClient($user);
        $odooTickets = [];

        foreach (TicketType::cases() as $type) {
            $ofType = array_filter($tickets, static fn (Ticket $ticket): bool => $ticket->getType() === $type);

            if ([] !== $ofType) {
                $ids = array_values(array_map(static fn (Ticket $ticket): int => $ticket->getOdooId(), $ofType));
                $odooTickets = [...$odooTickets, ...$this->ticketReader->findByIds($client, $type, $ids)];
            }
        }

        $refreshed = array_map($this->ticketStore->saveTicket(...), $odooTickets);
        $this->entityManager->flush();

        return $refreshed;
    }
}
