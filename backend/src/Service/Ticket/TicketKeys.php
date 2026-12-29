<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Entity\Ticket;
use App\Enum\TicketType;

/**
 * A set of tickets that is asked for single tickets, helpdesk tickets and tasks can share an id.
 */
final readonly class TicketKeys
{
    /** @var array<string, true> */
    private array $keys;

    /**
     * @param iterable<Ticket> $tickets
     */
    public function __construct(iterable $tickets)
    {
        $keys = [];

        foreach ($tickets as $ticket) {
            $keys[self::getKey($ticket->getType(), $ticket->getOdooId())] = true;
        }

        $this->keys = $keys;
    }

    public function has(TicketType $type, int $odooId): bool
    {
        return isset($this->keys[self::getKey($type, $odooId)]);
    }

    private static function getKey(TicketType $type, int $odooId): string
    {
        return $type->value.':'.$odooId;
    }
}
