<?php

declare(strict_types=1);

namespace App\Enum;

enum TicketFileState: string
{
    case Waiting = 'waiting';
    // A request is sending the file to Odoo.
    case Transferring = 'transferring';
    // It is unknown whether Odoo posted the note with the file.
    case Unclear = 'unclear';
}
