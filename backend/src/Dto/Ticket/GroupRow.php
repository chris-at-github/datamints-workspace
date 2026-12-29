<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Dto\Odoo\OdooGroup;
use App\Entity\GroupUsage;
use App\Enum\TicketType;

/**
 * A helpdesk team or project in the finder.
 */
final readonly class GroupRow
{
    public function __construct(
        public TicketType $type,
        public int $id,
        public string $name,
        public string $customer,
        public bool $pinned,
    ) {
    }

    public static function fromOdoo(OdooGroup $group, bool $pinned): self
    {
        return new self($group->type, $group->odooId, $group->name, $group->customer, $pinned);
    }

    public static function fromUsage(GroupUsage $usage): self
    {
        $group = $usage->getTicketGroup();

        return new self($group->getType(), $group->getOdooId(), $group->getName(), $group->getCustomer(), $usage->isPinned());
    }
}
