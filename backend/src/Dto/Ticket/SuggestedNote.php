<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class SuggestedNote
{
    public function __construct(
        // Markdown.
        public string $text,
        // Why the note should not be posted like this, empty if nothing speaks against it.
        public string $contradiction,
        // Smaller hints for the author.
        public string $feedback,
        // Null if the stage should stay. Otherwise the user confirms the stage before the note is posted.
        public ?StageSelection $stage = null,
    ) {
    }
}
