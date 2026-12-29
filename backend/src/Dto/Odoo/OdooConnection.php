<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

use App\Enum\OdooConnectionStatus;

final readonly class OdooConnection
{
    public function __construct(
        public OdooConnectionStatus $status,
    ) {
    }
}
