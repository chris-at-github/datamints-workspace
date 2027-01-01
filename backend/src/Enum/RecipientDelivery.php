<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * How Odoo tells a follower about a message.
 */
enum RecipientDelivery: string
{
    case Email = 'email';
    // Only within Odoo.
    case Inbox = 'inbox';
}
