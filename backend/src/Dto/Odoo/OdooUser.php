<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

final readonly class OdooUser
{
    public function __construct(
        public int $id,
        public ?string $language,
        public ?string $timeZone,
    ) {
    }
}
