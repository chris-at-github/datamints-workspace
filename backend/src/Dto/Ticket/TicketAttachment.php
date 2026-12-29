<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class TicketAttachment
{
    public function __construct(
        public int $id,
        public string $name,
        public string $mimeType,
        // In bytes.
        public int $size,
        // The download in Odoo.
        public string $url,
    ) {
    }
}
