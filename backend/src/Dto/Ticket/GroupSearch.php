<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * Groups that match a search, limited to the first ones.
 */
final readonly class GroupSearch
{
    /**
     * @param list<GroupRow> $groups
     */
    public function __construct(
        public array $groups,
        public int $total,
    ) {
    }
}
