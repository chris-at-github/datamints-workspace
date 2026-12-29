<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

final readonly class OdooReference
{
    public function __construct(
        public int $id,
        public string $name,
    ) {
    }
}
