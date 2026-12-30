<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\ReleaseStatus;

/**
 * The answer to Claude asking for a ticket.
 */
final readonly class ReleaseAnswer
{
    /**
     * @param list<TicketReference> $tickets the released tickets, or the ones the user is asked about
     */
    public function __construct(
        public ReleaseStatus $status,
        public array $tickets,
    ) {
    }
}
