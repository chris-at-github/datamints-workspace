<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\KnownStage;

final readonly class SuggestedMessage
{
    public function __construct(
        // Markdown.
        public string $text,
        // Why the message should not go out like this, empty if nothing speaks against it. Can name internal information.
        public string $contradiction,
        // Smaller hints for the author.
        public string $feedback,
        public ?KnownStage $proposedStage,
    ) {
    }
}
