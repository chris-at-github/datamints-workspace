<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketField;

final readonly class TicketTexts
{
    public function __construct(
        public TicketText $title,
        public TicketText $description,
        public TicketText $internalDescription,
    ) {
    }

    public function get(TicketField $field): TicketText
    {
        return match ($field) {
            TicketField::Title => $this->title,
            TicketField::Description => $this->description,
            TicketField::InternalDescription => $this->internalDescription,
        };
    }
}
