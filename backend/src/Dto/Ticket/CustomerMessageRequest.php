<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\KnownStage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CustomerMessageRequest
{
    public function __construct(
        // Markdown.
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public string $text,
        // What the AI proposed with the text.
        public ?KnownStage $proposedStage = null,
    ) {
    }
}
