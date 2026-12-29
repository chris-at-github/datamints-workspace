<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * The groups the finder offers before a search.
 */
final readonly class GroupLists
{
    /**
     * @param list<GroupRow> $pinned
     * @param list<GroupRow> $recent
     */
    public function __construct(
        public array $pinned,
        public array $recent,
    ) {
    }
}
