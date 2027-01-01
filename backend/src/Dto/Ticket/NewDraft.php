<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\TicketDraft;

/**
 * A draft the assistant of the user has created.
 */
final readonly class NewDraft
{
    public function __construct(
        public int $id,
        public string $title,
    ) {
    }

    public static function fromDraft(TicketDraft $draft): self
    {
        return new self((int) $draft->getId(), $draft->getTitle());
    }
}
