<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * A new address for one file. The token is only readable here.
 */
final readonly class PreparedUpload
{
    public function __construct(
        public int $id,
        public string $command,
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
