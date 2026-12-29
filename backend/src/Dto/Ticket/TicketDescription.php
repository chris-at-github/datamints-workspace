<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class TicketDescription
{
    public function __construct(
        // Safe for the browser, empty if there is no content.
        public string $html,
    ) {
    }
}
