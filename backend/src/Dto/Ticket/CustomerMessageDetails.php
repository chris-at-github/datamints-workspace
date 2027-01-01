<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\KnownStage;
use App\Enum\OutgoingState;

/**
 * A message to the customer that is not confirmed in Odoo.
 */
final readonly class CustomerMessageDetails
{
    /**
     * @param list<int>         $attachmentIds
     * @param list<WaitingFile> $files
     */
    public function __construct(
        public int $id,
        public int $version,
        // Markdown.
        public string $text,
        // Chosen attachments of the ticket.
        public array $attachmentIds,
        // New files, not in Odoo yet.
        public array $files,
        public ?KnownStage $proposedStage,
        public OutgoingState $state,
        // From then on Odoo can be asked for an unclear message.
        public ?\DateTimeImmutable $checkableAt,
        // Whether the last change of the assistant can be taken back.
        public bool $undoable,
        // False if the user wrote or changed it since, which an undo would lose.
        public bool $lastChangedByAssistant,
    ) {
    }
}
