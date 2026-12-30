<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * A new text for a note in Odoo and the version it is based on.
 */
final readonly class PostedNoteChange
{
    public function __construct(
        // Markdown.
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public string $text,
        #[Assert\NotBlank]
        public string $hash,
        public bool $acceptFormattingLoss = false,
    ) {
    }
}
