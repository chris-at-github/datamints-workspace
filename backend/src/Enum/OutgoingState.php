<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The way of a note or a message to the customer to Odoo.
 */
enum OutgoingState: string
{
    case Waiting = 'waiting';
    // A request is sending it to Odoo.
    case Posting = 'posting';
    // It is unknown whether Odoo has it.
    case Unclear = 'unclear';
    case Posted = 'posted';
}
