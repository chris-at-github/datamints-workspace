<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * An attachment as Claude can read it.
 */
final readonly class AttachmentContent
{
    public function __construct(
        public string $name,
        public string $mimeType,
        // In bytes.
        public int $size,
        // Encoded with Base64, null for all other files and images that are too large.
        public ?string $image = null,
        public ?string $text = null,
        // Whether the text is only the beginning.
        public bool $isCut = false,
    ) {
    }
}
