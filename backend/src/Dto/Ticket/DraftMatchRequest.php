<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The ticket in Odoo an unclear draft became, by its record id.
 */
final readonly class DraftMatchRequest
{
    public function __construct(
        #[Assert\Positive]
        public int $id,
    ) {
    }
}
