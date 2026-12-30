<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * A change of the user that can be taken back.
 */
final readonly class TicketRevisionDetails
{
    /**
     * @param list<RevisionText> $texts
     */
    public function __construct(
        public int $id,
        public \DateTimeImmutable $createdAt,
        public array $texts,
    ) {
    }
}
