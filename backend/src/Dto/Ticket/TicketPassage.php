<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * A part of a text and what replaces it.
 */
final readonly class TicketPassage
{
    public function __construct(
        public string $old,
        public string $new,
    ) {
    }
}
