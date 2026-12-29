<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class TicketEntryChange
{
    public function __construct(
        public bool $archived,
    ) {
    }
}
