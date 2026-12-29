<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The helpdesk team or project a draft is created in, by its Odoo id.
 */
final readonly class TicketDraftTarget
{
    public function __construct(
        public TicketType $type,
        #[Assert\Positive]
        public int $id,
    ) {
    }
}
