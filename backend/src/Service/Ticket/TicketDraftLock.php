<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Entity\TicketDraft;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Changes a draft while no other request can, so checking its state and changing it is one step.
 */
final readonly class TicketDraftLock
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Reads the draft again, runs the action and saves. Never call Odoo in the action, the row stays locked meanwhile.
     * An exception in it would close the entity manager, so errors have to be returned.
     *
     * @template T
     *
     * @param \Closure(TicketDraft): T $action
     *
     * @return T
     */
    public function run(TicketDraft $draft, \Closure $action): mixed
    {
        return $this->entityManager->wrapInTransaction(function () use ($draft, $action): mixed {
            $this->entityManager->refresh($draft, LockMode::PESSIMISTIC_WRITE);

            return $action($draft);
        });
    }
}
