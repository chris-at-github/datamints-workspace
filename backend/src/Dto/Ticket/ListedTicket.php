<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\TicketEntry;
use App\Enum\OutgoingState;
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
        // Files without a note that are not in Odoo yet.
        public bool $hasWaitingFiles,
        // Own notes that are not confirmed in Odoo.
        public bool $hasUnpostedNotes,
        // The state of an own message to the customer that is not confirmed in Odoo, null without one.
        public ?OutgoingState $customerMessage,
        // For the Claude of the user.
        public bool $released,
    ) {
    }

    public static function fromEntry(TicketEntry $entry, string $odooUrl, bool $available, bool $hasWaitingFiles, bool $hasUnpostedNotes, ?OutgoingState $customerMessage): self
    {
        $ticket = $entry->getTicket();

        return new self($ticket->getType(), $ticket->getOdooId(), $ticket->getNumber(), $ticket->getTitle(), $ticket->getStage(), $ticket->getTicketGroup()?->getName() ?? '', $odooUrl, $entry->getLastActivityAt(), $available, $hasWaitingFiles, $hasUnpostedNotes, $customerMessage, $entry->isReleased());
    }
}
