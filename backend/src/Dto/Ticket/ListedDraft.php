<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Enum\TicketDraftState;
use App\Enum\TicketType;

/**
 * A draft in the list of its author.
 */
final readonly class ListedDraft
{
    public function __construct(
        public int $id,
        public TicketDraftState $state,
        public string $title,
        // Unknown until a target is chosen.
        public ?TicketType $type,
        public string $group,
        // The parent task of a subtask.
        public ?TicketReference $parent,
        public \DateTimeImmutable $lastActivityAt,
        public bool $byAssistant,
    ) {
    }

    public static function fromDraft(TicketDraft $draft, \DateTimeImmutable $now): self
    {
        $parent = $draft->getParent();

        return new self(
            (int) $draft->getId(),
            $draft->getState($now),
            $draft->getTitle(),
            $draft->getTargetType(),
            ($parent?->getTicketGroup() ?? $draft->getTargetGroup())?->getName() ?? '',
            $parent instanceof Ticket ? TicketReference::fromTicket($parent) : null,
            $draft->getLastActivityAt(),
            $draft->isWrittenByClaude(),
        );
    }
}
