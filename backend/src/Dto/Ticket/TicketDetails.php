<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketType;

final readonly class TicketDetails
{
    /**
     * @param list<RelatedTicket> $subtasks
     */
    public function __construct(
        public TicketType $type,
        public int $id,
        public string $number,
        public string $title,
        public string $stage,
        public string $group,
        public string $odooUrl,
        public ?RelatedTicket $parent,
        public array $subtasks,
        // Whether the ticket is in the user's list, archived tickets included.
        public bool $added,
        public bool $archived,
        public bool $favorite,
    ) {
    }
}
