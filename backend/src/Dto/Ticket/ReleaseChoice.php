<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The ticket of a request that is released.
 */
final readonly class ReleaseChoice
{
    public function __construct(
        public TicketType $type,
        #[Assert\Positive]
        public int $id,
    ) {
    }
}
