<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * What the AI made of a draft.
 */
final readonly class PreparedTexts
{
    public function __construct(
        public TicketDraftTexts $texts,
        // Notes for the author, e.g. missing information. Not part of the ticket.
        public string $feedback,
    ) {
    }
}
