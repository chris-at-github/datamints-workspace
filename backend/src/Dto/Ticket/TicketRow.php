<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Dto\Odoo\OdooTicket;
use App\Entity\Ticket;
use App\Enum\TicketType;

/**
 * A ticket in the finder.
 */
final readonly class TicketRow
{
    public function __construct(
        public TicketType $type,
        // Id of the Odoo record, the number can differ from it.
        public int $id,
        public string $number,
        public string $title,
        public string $stage,
        // Name of the helpdesk team or project.
        public string $group,
        public bool $favorite,
        // Whether the ticket is in the user's list.
        public bool $added,
    ) {
    }

    public static function fromOdoo(OdooTicket $ticket, bool $favorite, bool $added): self
    {
        return new self($ticket->type, $ticket->odooId, $ticket->number, $ticket->title, $ticket->stage, $ticket->group->name ?? '', $favorite, $added);
    }

    public static function fromTicket(Ticket $ticket, bool $favorite, bool $added): self
    {
        return new self($ticket->getType(), $ticket->getOdooId(), $ticket->getNumber(), $ticket->getTitle(), $ticket->getStage(), $ticket->getTicketGroup()?->getName() ?? '', $favorite, $added);
    }
}
