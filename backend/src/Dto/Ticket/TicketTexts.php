<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class TicketTexts
{
    public function __construct(
        public TicketText $title,
        public TicketText $description,
        public TicketText $internalDescription,
    ) {
    }
}
