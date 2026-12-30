<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\McpCall;

/**
 * What Claude did with a ticket.
 */
final readonly class McpCallDetails
{
    public function __construct(
        public int $id,
        public string $tool,
        // "ok", the answer to a request or the code of an error.
        public string $result,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    public static function fromCall(McpCall $call): self
    {
        return new self((int) $call->getId(), $call->getTool(), $call->getResult(), $call->getCreatedAt());
    }
}
