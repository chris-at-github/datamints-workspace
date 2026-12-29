<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketCreationWarning;
use App\Enum\TicketType;

/**
 * The ticket a draft became.
 */
final readonly class CreatedTicket
{
    /**
     * @param list<TicketCreationWarning> $warnings
     */
    public function __construct(
        public TicketType $type,
        public int $id,
        public array $warnings,
    ) {
    }
}
