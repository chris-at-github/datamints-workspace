<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * The open tickets of a group.
 */
final readonly class GroupTickets
{
    /**
     * @param list<TicketRow> $tickets
     */
    public function __construct(
        public GroupRow $group,
        public array $tickets,
    ) {
    }
}
