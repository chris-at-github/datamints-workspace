<?php

declare(strict_types=1);

namespace App\Enum;

enum TicketDescriptionField: string
{
    // The customer can see it in the portal.
    case Public = 'public';
    case Internal = 'internal';

    public function getOdooField(): string
    {
        return match ($this) {
            self::Public => 'description',
            self::Internal => 'internal_description',
        };
    }
}
