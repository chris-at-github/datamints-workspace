<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class FileTransferResult
{
    /**
     * @param list<WaitingFile> $files
     */
    public function __construct(
        // The files that are still not in Odoo.
        public array $files,
        // Why Odoo refused a file while others arrived.
        public ?string $refusal,
    ) {
    }
}
