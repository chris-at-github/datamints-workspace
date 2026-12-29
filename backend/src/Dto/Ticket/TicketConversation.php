<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class TicketConversation
{
    /**
     * @param list<TicketMessage>    $messages    the latest first
     * @param list<TicketAttachment> $attachments
     */
    public function __construct(
        public array $messages,
        public array $attachments,
    ) {
    }
}
