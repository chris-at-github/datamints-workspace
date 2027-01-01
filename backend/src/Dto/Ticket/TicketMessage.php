<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class TicketMessage
{
    /**
     * @param list<string> $attachments names of the files
     */
    public function __construct(
        public int $id,
        public \DateTimeImmutable $date,
        public string $author,
        // A note the customer cannot see.
        public bool $internal,
        // Safe for the browser.
        public string $html,
        public array $attachments,
        // An own note the user can change here.
        public bool $editable = false,
        // Written by Claude for the user. Only the user gets to know.
        public bool $byAssistant = false,
    ) {
    }
}
