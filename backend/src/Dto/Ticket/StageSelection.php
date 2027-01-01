<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * The stages a ticket can go to together with a message or note.
 */
final readonly class StageSelection
{
    /**
     * @param list<StageOption> $options without the current stage
     */
    public function __construct(
        // Null if the ticket has no stage.
        public ?StageOption $current,
        public array $options,
        // Id of the option the AI proposes, null to keep the stage.
        public ?int $proposed,
    ) {
    }
}
