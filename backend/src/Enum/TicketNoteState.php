<?php

declare(strict_types=1);

namespace App\Enum;

enum TicketNoteState: string
{
    case Waiting = 'waiting';
    // A request is sending the note to Odoo.
    case Posting = 'posting';
    // It is unknown whether Odoo has the note.
    case Unclear = 'unclear';
    case Posted = 'posted';
}
