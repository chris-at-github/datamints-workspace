<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * What the AI made of a description.
 */
final readonly class SuggestedTexts
{
    public function __construct(
        // Another one than in Odoo only if the instruction asked for it.
        public string $title,
        // The whole description as Markdown.
        public string $text,
        // The versions the AI started from.
        public TicketTexts $base,
        // Why the text should not be written like this, empty if nothing speaks against it.
        public string $contradiction,
        // Smaller hints for the author.
        public string $feedback,
    ) {
    }
}
