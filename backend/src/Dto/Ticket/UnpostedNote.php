<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketNoteState;

/**
 * An own note that is not confirmed in Odoo.
 */
final readonly class UnpostedNote
{
    /**
     * @param list<WaitingFile> $files
     */
    public function __construct(
        public int $id,
        // Markdown.
        public string $text,
        public TicketNoteState $state,
        public \DateTimeImmutable $createdAt,
        public array $files,
        public bool $byAssistant,
    ) {
    }
}
