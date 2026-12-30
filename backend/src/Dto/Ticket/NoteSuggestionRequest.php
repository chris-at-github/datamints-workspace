<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\TicketFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The text for a note, and what the AI should do with it.
 */
final readonly class NoteSuggestionRequest
{
    // More than a new note can have, a posted one may have got files in Odoo.
    private const int MAX_FILES = 100;

    /**
     * @param list<string> $files names of the files of the note
     */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public string $text,
        // Empty to word the note by the rules alone.
        #[Assert\Length(max: PreparationRequest::MAX_INSTRUCTION_LENGTH)]
        public string $instruction = '',
        #[Assert\Count(max: self::MAX_FILES)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: TicketFile::NAME_LENGTH)])]
        public array $files = [],
        // The note that is changed. Its old text would contradict the new one.
        public ?int $message = null,
    ) {
    }
}
