<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

/**
 * An internal Odoo user whose password was accepted.
 */
final readonly class OdooIdentity
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $language,
        public ?string $timeZone,
    ) {
    }
}
