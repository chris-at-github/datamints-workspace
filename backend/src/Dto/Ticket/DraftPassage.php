<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketField;

/**
 * A part of one text of a draft and what replaces it.
 */
final readonly class DraftPassage
{
    public function __construct(
        public TicketField $field,
        public TicketPassage $passage,
    ) {
    }
}
