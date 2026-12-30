<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketField;

/**
 * The versions in Odoo the user agreed to replace, needed for every field of the revision.
 */
final readonly class RestorationRequest
{
    public function __construct(
        public string $title = '',
        public string $description = '',
        public string $internalDescription = '',
    ) {
    }

    public function getHash(TicketField $field): string
    {
        return match ($field) {
            TicketField::Title => $this->title,
            TicketField::Description => $this->description,
            TicketField::InternalDescription => $this->internalDescription,
        };
    }
}
