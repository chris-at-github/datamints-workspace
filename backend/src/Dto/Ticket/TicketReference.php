<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Dto\Odoo\OdooTicket;
use App\Entity\Ticket;
use App\Enum\TicketType;

/**
 * A ticket as the last known state has it.
 */
final readonly class TicketReference
{
    public function __construct(
        public TicketType $type,
        public int $id,
        public string $number,
        public string $title,
        public string $group,
    ) {
    }

    public static function fromOdoo(OdooTicket $ticket): self
    {
        return new self($ticket->type, $ticket->odooId, $ticket->number, $ticket->title, $ticket->group->name ?? '');
    }

    public static function fromTicket(Ticket $ticket): self
    {
        return new self($ticket->getType(), $ticket->getOdooId(), $ticket->getNumber(), $ticket->getTitle(), $ticket->getTicketGroup()?->getName() ?? '');
    }
}
