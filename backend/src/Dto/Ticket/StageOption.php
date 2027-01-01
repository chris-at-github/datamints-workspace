<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

final readonly class StageOption
{
    public function __construct(
        public int $id,
        public string $name,
    ) {
    }
}
