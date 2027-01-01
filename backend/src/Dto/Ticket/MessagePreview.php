<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class MessagePreview
{
    /**
     * @param list<string> $forbidden names of the formatting a message cannot have
     */
    public function __construct(
        // Like Odoo gets it, cleaned for the browser.
        public string $html,
        public array $forbidden,
    ) {
    }
}
