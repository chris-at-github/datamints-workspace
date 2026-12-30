<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\FormattingLoss;

/**
 * A text of a ticket for the editor.
 */
final readonly class TicketText
{
    /**
     * @param list<FormattingLoss> $losses what gets lost when the text is changed
     */
    public function __construct(
        // Markdown for the descriptions, null if it is too long to be edited here.
        public ?string $text,
        // The version in Odoo, sent back with a change.
        public string $hash,
        public array $losses,
    ) {
    }
}
