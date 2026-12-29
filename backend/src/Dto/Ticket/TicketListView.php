<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class TicketListView
{
    /**
     * @param list<ListedTicket> $tickets
     * @param list<ListedDraft>  $drafts
     */
    public function __construct(
        public array $tickets,
        // Sent separately, the client sorts them in by their last activity.
        public array $drafts,
        // Code of the error if Odoo did not answer and the list shows the last known values.
        public ?string $refreshError,
    ) {
    }
}
