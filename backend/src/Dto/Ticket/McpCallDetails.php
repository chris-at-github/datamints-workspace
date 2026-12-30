<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\McpCall;

/**
 * What Claude did with a ticket.
 */
final readonly class McpCallDetails
{
    /**
     * @param list<string> $details the changed fields or the number of a new subtask
     */
    public function __construct(
        public int $id,
        public string $tool,
        // "ok", "started", the answer to a request or the code of an error.
        public string $result,
        public array $details,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    public static function fromCall(McpCall $call): self
    {
        return new self((int) $call->getId(), $call->getTool(), $call->getResult(), $call->getDetails(), $call->getCreatedAt());
    }
}
