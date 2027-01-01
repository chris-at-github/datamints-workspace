<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\RecipientDelivery;

final readonly class MessageRecipient
{
    public function __construct(
        // Of the contact in Odoo.
        public int $id,
        public string $name,
        // Empty if Odoo has none, then no email can arrive.
        public string $email,
        public RecipientDelivery $delivery,
    ) {
    }
}
