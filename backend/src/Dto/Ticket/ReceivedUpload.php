<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * What curl shows after a file arrived.
 */
final readonly class ReceivedUpload
{
    public function __construct(
        // For the tool post_note, not needed for a draft.
        public int $upload,
        public string $name,
        // In bytes.
        public int $size,
    ) {
    }
}
