<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What Claude learns when it asks for a ticket.
 */
enum ReleaseStatus: string
{
    case Released = 'released';
    // The user has not answered yet.
    case Pending = 'pending';
    case Rejected = 'rejected';
}
