<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\CustomerMessage;

/**
 * A message to the customer the assistant of the user has prepared.
 */
final readonly class NewMessage
{
    public function __construct(
        public int $id,
        public TicketReference $ticket,
    ) {
    }

    public static function fromMessage(CustomerMessage $message): self
    {
        return new self((int) $message->getId(), TicketReference::fromTicket($message->getTicket()));
    }
}
