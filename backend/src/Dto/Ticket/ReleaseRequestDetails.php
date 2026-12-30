<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\ReleaseRequest;

/**
 * An open request of Claude.
 */
final readonly class ReleaseRequestDetails
{
    /**
     * @param list<TicketReference> $tickets two if a helpdesk ticket and a task share the number
     */
    public function __construct(
        public int $id,
        public string $number,
        public \DateTimeImmutable $createdAt,
        public array $tickets,
    ) {
    }

    public static function fromRequest(ReleaseRequest $request): self
    {
        return new self((int) $request->getId(), $request->getNumber(), $request->getCreatedAt(), $request->getCandidates());
    }
}
