<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketField;

/**
 * A text from before a change.
 */
final readonly class RevisionText
{
    public function __construct(
        public TicketField $field,
        // Markdown for the descriptions, null if it is too long to be shown.
        public ?string $text,
        // The version the change left in Odoo, null if that is not known. Another one there means a later change.
        public ?string $writtenHash,
    ) {
    }
}
