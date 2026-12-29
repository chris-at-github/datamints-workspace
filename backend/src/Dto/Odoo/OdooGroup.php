<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

use App\Enum\TicketType;

/**
 * A helpdesk team or a project as Odoo returned it.
 */
final readonly class OdooGroup
{
    public function __construct(
        public TicketType $type,
        public int $odooId,
        public string $name,
        // Teams have none in Odoo.
        public string $customer,
    ) {
    }
}
