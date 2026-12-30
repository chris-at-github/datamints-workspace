<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Entity\User;
use App\Repository\TicketEntryRepository;
use Psr\Clock\ClockInterface;

/**
 * Moves tickets nobody worked on to the archive. Runs when the list is opened, it is only about a clear list.
 */
final readonly class TicketArchiver
{
    private const string INACTIVITY = '-10 days';

    public function __construct(
        private TicketEntryRepository $entryRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Tickets with something that did not reach Odoo stay in the list, it would be forgotten otherwise.
     */
    public function archiveInactive(User $user): void
    {
        $now = $this->clock->now();
        $this->entryRepository->archiveInactive($user, $now->modify(self::INACTIVITY), $now);
    }
}
