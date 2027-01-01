<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PreparationRequest
{
    public const int MAX_INSTRUCTION_LENGTH = 10_000;

    public function __construct(
        // Of the draft that was read.
        public int $version,
        // Empty to prepare the draft by the rules alone.
        #[Assert\Length(max: self::MAX_INSTRUCTION_LENGTH)]
        public string $instruction = '',
    ) {
    }
}
