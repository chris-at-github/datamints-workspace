<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class HealthStatus
{
    public function __construct(
        public bool $healthy,
        public bool $database,
    ) {
    }
}
