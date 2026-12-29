<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooGroup;
use App\Dto\Odoo\OdooTicket;
use App\Entity\Ticket;
use App\Entity\TicketGroup;
use App\Enum\TicketType;
use App\Repository\TicketGroupRepository;
use App\Repository\TicketRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Keeps the last known state of tickets and groups. The caller flushes the entity manager.
 */
final readonly class TicketStore
{
    public function __construct(
        private TicketRepository $ticketRepository,
        private TicketGroupRepository $groupRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function saveTicket(OdooTicket $odooTicket): Ticket
    {
        $group = $odooTicket->group instanceof \App\Dto\Odoo\OdooReference ? $this->findOrCreateGroup($odooTicket->type, $odooTicket->group->id, $odooTicket->group->name) : null;
        $ticket = $this->ticketRepository->findByOdooId($odooTicket->type, $odooTicket->odooId);

        if (!$ticket instanceof Ticket) {
            $ticket = new Ticket($odooTicket, $group);
            $this->entityManager->persist($ticket);
        } else {
            $ticket->update($odooTicket, $group);
        }

        return $ticket;
    }

    public function saveGroup(OdooGroup $odooGroup): TicketGroup
    {
        $group = $this->findOrCreateGroup($odooGroup->type, $odooGroup->odooId, $odooGroup->name);
        $group->setCustomer($odooGroup->customer);

        return $group;
    }

    private function findOrCreateGroup(TicketType $type, int $odooId, string $name): TicketGroup
    {
        $group = $this->groupRepository->findByOdooId($type, $odooId);

        if (!$group instanceof TicketGroup) {
            $group = new TicketGroup($type, $odooId, $name);
            $this->entityManager->persist($group);
            // Several new tickets can belong to the same new group, the next one has to find it.
            $this->entityManager->flush();
        } else {
            $group->rename($name);
        }

        return $group;
    }
}
