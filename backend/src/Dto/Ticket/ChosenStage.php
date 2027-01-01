<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * The stage a ticket gets after sending.
 */
final readonly class ChosenStage
{
    public function __construct(
        public int $id,
        // The stage the ticket had when the user chose, null if it had none.
        public ?int $seen,
    ) {
    }
}
