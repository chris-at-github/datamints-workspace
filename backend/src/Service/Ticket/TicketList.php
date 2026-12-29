<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\ListedTicket;
use App\Dto\Ticket\TicketListView;
use App\Entity\Ticket;
use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\TicketEntryRepository;
use App\Service\Odoo\OdooAccount;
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
        private OdooTicketReader $ticketReader,
        private TicketStore $ticketStore,
        private TicketEntryRepository $entryRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Refreshes the tickets from Odoo and falls back to the last known values.
     */
    public function getView(User $user, bool $archived): TicketListView
    {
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

        return new TicketListView(
            array_map(static fn (TicketEntry $entry): ListedTicket => ListedTicket::fromEntry($entry, $available->has($entry->getTicket()->getType(), $entry->getTicket()->getOdooId())), $entries),
            $refreshError,
        );
    }

    /**
     * Adds a ticket or restores it from the archive.
     *
     * @throws ApiProblemException if the ticket does not exist or the user may not read it
     * @throws OdooException
     */
    public function add(User $user, TicketType $type, int $odooId): void
    {
        $entry = $this->entryRepository->findOneOfUser($user, $type, $odooId);

        if ($entry instanceof TicketEntry) {
            $entry->restore($this->clock->now());
        } else {
            $ticket = $this->ticketStore->saveTicket($this->ticketReader->get($this->odooAccount->createClient($user), $type, $odooId));
            $this->entityManager->persist(new TicketEntry($user, $ticket, $this->clock->now()));
        }

        $this->entityManager->flush();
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

    public function remove(User $user, TicketType $type, int $odooId): void
    {
        $entry = $this->entryRepository->findOneOfUser($user, $type, $odooId);

        if ($entry instanceof TicketEntry) {
            $this->entityManager->remove($entry);
            $this->entityManager->flush();
        }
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
