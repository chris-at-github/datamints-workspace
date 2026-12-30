<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * A ticket for the own list.
 */
final readonly class TicketEntryRequest
{
    public function __construct(
        // Whether to release it for Claude.
        public bool $released = false,
    ) {
    }
}
