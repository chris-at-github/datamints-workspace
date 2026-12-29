<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\TicketGroup;
use App\Enum\TicketType;

/**
 * The helpdesk team or project chosen for a draft.
 */
final readonly class DraftGroup
{
    public function __construct(
        public TicketType $type,
        public int $id,
        public string $name,
        public string $customer,
    ) {
    }

    public static function fromGroup(TicketGroup $group): self
    {
        return new self($group->getType(), $group->getOdooId(), $group->getName(), $group->getCustomer());
    }
}
