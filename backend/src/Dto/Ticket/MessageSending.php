<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * Everything the user has to see before a message goes to the customer.
 */
final readonly class MessageSending
{
    /**
     * @param list<MessageRecipient> $recipients
     * @param list<TicketAttachment> $attachments chosen ones of the ticket
     * @param list<WaitingFile>      $files       new ones
     */
    public function __construct(
        // Identifies what is shown here. Sending needs it, so nothing goes out that the user has not seen.
        public string $state,
        // Like Odoo gets it, cleaned for the browser.
        public string $html,
        public array $recipients,
        public array $attachments,
        public array $files,
        public StageSelection $stage,
    ) {
    }
}
