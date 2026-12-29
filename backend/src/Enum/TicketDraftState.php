<?php

declare(strict_types=1);

namespace App\Enum;

enum TicketDraftState: string
{
    case Open = 'open';
    // A request is creating the ticket in Odoo.
    case Creating = 'creating';
    // It is unknown whether Odoo created the ticket.
    case Unclear = 'unclear';
    // The ticket exists in Odoo.
    case Created = 'created';
}
