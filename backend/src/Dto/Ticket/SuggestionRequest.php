<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The texts as they are in the editor, and what the AI should change.
 */
final readonly class SuggestionRequest
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: PreparationRequest::MAX_INSTRUCTION_LENGTH)]
        public string $instruction,
        #[Assert\Length(max: TicketDraftRequest::MAX_TITLE_LENGTH)]
        public string $title,
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public string $description,
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public string $internalDescription,
        public bool $includeConversation = false,
    ) {
    }
}
