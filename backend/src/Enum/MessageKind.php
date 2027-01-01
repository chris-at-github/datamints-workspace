<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Who sees what is posted on a ticket.
 */
enum MessageKind: string
{
    // Only the team.
    case Note = 'note';
    // The customer, who also gets an email.
    case CustomerMessage = 'message';

    public function getOdooSubtype(): string
    {
        return match ($this) {
            self::Note => 'mail.mt_note',
            self::CustomerMessage => 'mail.mt_comment',
        };
    }
}
