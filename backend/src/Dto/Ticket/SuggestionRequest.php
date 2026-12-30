<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketField;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A text the AI should work into a description, or what it should change there.
 */
final readonly class SuggestionRequest
{
    public function __construct(
        #[Assert\NotEqualTo(TicketField::Title)]
        public TicketField $field,
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public string $text = '',
        #[Assert\Length(max: PreparationRequest::MAX_INSTRUCTION_LENGTH)]
        public string $instruction = '',
    ) {
    }

    #[Assert\IsTrue(message: 'Either a text or an instruction is needed.')]
    public function hasContent(): bool
    {
        return '' !== trim($this->text) || $this->hasInstruction();
    }

    public function hasInstruction(): bool
    {
        return '' !== trim($this->instruction);
    }
}
