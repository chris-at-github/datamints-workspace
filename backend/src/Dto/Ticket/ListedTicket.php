<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\TicketEntry;
use App\Enum\TicketType;

/**
 * A ticket in the list of a user.
 */
final readonly class ListedTicket
{
    public function __construct(
        public TicketType $type,
        public int $id,
        public string $number,
        public string $title,
        public string $stage,
        public string $group,
        public string $odooUrl,
        public \DateTimeImmutable $lastActivityAt,
        // False if Odoo no longer returns the ticket to the user.
        public bool $available,
    ) {
    }

    public static function fromEntry(TicketEntry $entry, string $odooUrl, bool $available): self
    {
        $ticket = $entry->getTicket();

        return new self($ticket->getType(), $ticket->getOdooId(), $ticket->getNumber(), $ticket->getTitle(), $ticket->getStage(), $ticket->getTicketGroup()?->getName() ?? '', $odooUrl, $entry->getLastActivityAt(), $available);
    }
}
