<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Why the stage of a ticket did not change. The message or note is in Odoo anyway.
 */
enum StageProblem: string
{
    // Somebody else changed it since the user has seen it.
    case ChangedMeanwhile = 'changed_meanwhile';
    // The ticket can no longer go there.
    case Unavailable = 'unavailable';
    // Odoo refused or did not confirm the change.
    case Failed = 'failed';
}
