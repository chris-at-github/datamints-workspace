<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * The changed values, null for the ones that were not sent.
 */
final readonly class TicketEntryChange
{
    public function __construct(
        public ?bool $archived = null,
        public ?bool $released = null,
    ) {
    }
}
