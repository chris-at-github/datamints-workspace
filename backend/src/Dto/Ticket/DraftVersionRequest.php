<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * The version of the draft that was read.
 */
final readonly class DraftVersionRequest
{
    public function __construct(
        public int $version,
    ) {
    }
}
