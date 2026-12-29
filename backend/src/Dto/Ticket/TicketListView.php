<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class TicketListView
{
    /**
     * @param list<ListedTicket> $tickets
     */
    public function __construct(
        public array $tickets,
        // Code of the error if Odoo did not answer and the list shows the last known values.
        public ?string $refreshError,
    ) {
    }
}
