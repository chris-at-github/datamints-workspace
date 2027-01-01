<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\TicketFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The text for a message to the customer, and what the AI should do with it.
 */
final readonly class MessageSuggestionRequest
{
    private const int MAX_FILES = 110;

    /**
     * @param list<string> $files names of the files that go out with the message
     */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public string $text,
        // Empty to word the message by the rules alone.
        #[Assert\Length(max: PreparationRequest::MAX_INSTRUCTION_LENGTH)]
        public string $instruction = '',
        #[Assert\Count(max: self::MAX_FILES)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: TicketFile::NAME_LENGTH)])]
        public array $files = [],
    ) {
    }
}
