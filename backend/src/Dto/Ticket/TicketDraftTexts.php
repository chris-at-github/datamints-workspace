<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * The texts of a draft that the AI prepares, the descriptions as Markdown.
 */
final readonly class TicketDraftTexts
{
    public function __construct(
        public string $title,
        public string $description,
        public string $internalDescription,
    ) {
    }

    public function equals(self $texts): bool
    {
        return $this->title === $texts->title
            && $this->description === $texts->description
            && $this->internalDescription === $texts->internalDescription;
    }
}
