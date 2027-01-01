<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\StageProblem;

final readonly class MessageSendingResult
{
    public function __construct(
        // False only after asking Odoo for an unclear message: it never arrived and is a draft again.
        public bool $sent,
        // Why the stage did not change, null if it did or was not meant to.
        public ?StageProblem $stageProblem,
    ) {
    }
}
