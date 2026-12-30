<?php

declare(strict_types=1);

namespace App\Entity;

use App\Dto\Odoo\OdooTicket;
use App\Enum\TicketType;
use App\Repository\TicketRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The last known state of a helpdesk ticket or project task in Odoo, shared by all users.
 */
#[ORM\Entity(repositoryClass: TicketRepository::class)]
#[ORM\Table(name: 'odoo_ticket')]
#[ORM\UniqueConstraint(fields: ['type', 'odooId'])]
class Ticket
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16)]
    private TicketType $type;

    #[ORM\Column]
    private int $odooId;

    #[ORM\Column(length: 64)]
    private string $number;

    // Odoo does not limit the length.
    #[ORM\Column(type: Types::TEXT)]
    private string $title;

    #[ORM\Column(length: 255)]
    private string $stage;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?TicketGroup $ticketGroup = null;

    public function __construct(OdooTicket $ticket, ?TicketGroup $group)
    {
        $this->type = $ticket->type;
        $this->odooId = $ticket->odooId;
        $this->update($ticket, $group);
    }

    public function update(OdooTicket $ticket, ?TicketGroup $group): void
    {
        $this->number = $ticket->number;
        $this->title = $ticket->title;
        $this->stage = $ticket->stage;
        $this->ticketGroup = $group;
    }

    public function rename(string $title): void
    {
        $this->title = $title;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): TicketType
    {
        return $this->type;
    }

    public function getOdooId(): int
    {
        return $this->odooId;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getStage(): string
    {
        return $this->stage;
    }

    public function getTicketGroup(): ?TicketGroup
    {
        return $this->ticketGroup;
    }
}
