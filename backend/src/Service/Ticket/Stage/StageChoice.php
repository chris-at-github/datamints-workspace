<?php

declare(strict_types=1);

namespace App\Service\Ticket\Stage;

use App\Dto\Odoo\OdooReference;
use App\Dto\Odoo\OdooStage;
use App\Dto\Odoo\OdooTicketStage;
use App\Dto\Ticket\StageOption;
use App\Dto\Ticket\StageSelection;
use App\Enum\KnownStage;

/**
 * Decides which stages a ticket can go to.
 */
final readonly class StageChoice
{
    public function select(OdooTicketStage $ticket, ?KnownStage $proposal): StageSelection
    {
        return new StageSelection(
            $ticket->current instanceof OdooReference ? new StageOption($ticket->current->id, $ticket->current->name) : null,
            array_map(static fn (OdooStage $stage): StageOption => new StageOption($stage->id, $stage->name), $this->findOptions($ticket)),
            $proposal instanceof KnownStage ? $this->findProposed($ticket, $proposal)?->id : null,
        );
    }

    /**
     * What the user can choose: the known stages, or every open one if the team or project has no stage to hand a
     * ticket over to the customer. A closed ticket stays closed.
     *
     * @return list<OdooStage>
     */
    public function findOptions(OdooTicketStage $ticket): array
    {
        $current = $ticket->getCurrentStage();

        if (!$current instanceof OdooStage || $current->isClosed()) {
            return [];
        }

        $hasHandover = array_any($ticket->stages, static fn (OdooStage $stage): bool => $stage->is(KnownStage::Acceptance) || $stage->is(KnownStage::Waiting));

        return array_values(array_filter(
            $ticket->stages,
            static fn (OdooStage $stage): bool => $stage->id !== $current->id
                && !$stage->isClosed()
                && !$stage->contactsCustomer
                && (!$hasHandover || array_any(KnownStage::cases(), $stage->is(...))),
        ));
    }

    /**
     * @return list<KnownStage> what the AI can propose
     */
    public function findProposable(OdooTicketStage $ticket): array
    {
        return array_values(array_filter(KnownStage::cases(), fn (KnownStage $stage): bool => $this->findProposed($ticket, $stage) instanceof OdooStage));
    }

    /**
     * "In Bearbeitung" is no proposal for a ticket that has come further, e.g. "Testen". The user can still choose it.
     */
    private function findProposed(OdooTicketStage $ticket, KnownStage $proposal): ?OdooStage
    {
        $target = array_find($this->findOptions($ticket), static fn (OdooStage $stage): bool => $stage->is($proposal));
        $current = $ticket->getCurrentStage();

        if (KnownStage::InProgress !== $proposal || !$target instanceof OdooStage || !$current instanceof OdooStage) {
            return $target;
        }

        $isPaused = $current->is(KnownStage::Acceptance) || $current->is(KnownStage::Waiting);
        $isEarlier = array_search($current, $ticket->stages, true) < array_search($target, $ticket->stages, true);

        return $isPaused || $isEarlier ? $target : null;
    }
}
