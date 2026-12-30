<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The texts of a ticket that can be changed.
 */
enum TicketField: string
{
    case Title = 'title';
    // The customer can see it in the portal.
    case Description = 'description';
    case InternalDescription = 'internalDescription';

    public function getOdooField(): string
    {
        return match ($this) {
            self::Title => 'name',
            self::Description => 'description',
            self::InternalDescription => 'internal_description',
        };
    }

    /**
     * Whether Odoo stores HTML.
     */
    public function isHtml(): bool
    {
        return self::Title !== $this;
    }
}
