<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\StageProblem;

/**
 * A note the assistant has posted together with a stage.
 */
final readonly class PostedNote
{
    public function __construct(
        // Id of the message in Odoo.
        public int $message,
        // Where the ticket is now. Null if no stage was chosen or Odoo did not tell.
        public ?string $stage = null,
        public bool $hasChosenStage = false,
        // Only known for the call that tried it.
        public ?StageProblem $stageProblem = null,
    ) {
    }
}
