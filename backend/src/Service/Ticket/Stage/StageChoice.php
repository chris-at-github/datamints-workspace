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
    /**
     * @param int|null $openSubtasks see OpenSubtasks
     */
    public function select(OdooTicketStage $ticket, ?KnownStage $proposal, ?int $openSubtasks = 0): StageSelection
    {
        return new StageSelection(
            $ticket->current instanceof OdooReference ? new StageOption($ticket->current->id, $ticket->current->name) : null,
            array_map(static fn (OdooStage $stage): StageOption => new StageOption($stage->id, $stage->name), $this->findOptions($ticket)),
            $proposal instanceof KnownStage ? $this->findProposed($ticket, $proposal)?->id : null,
            $this->findClosing($ticket)?->id,
            true === $ticket->getCurrentStage()?->isClosed(),
            $openSubtasks,
        );
    }

    /**
     * What the user can choose: the known stages, or every open one if the team or project has no stage to hand a
     * ticket over to the customer, and "Erledigt". A ticket in "Erledigt" can only be opened again, one in another closed
     * stage stays there.
     *
     * @return list<OdooStage>
     */
    public function findOptions(OdooTicketStage $ticket): array
    {
        $current = $ticket->getCurrentStage();

        if (!$current instanceof OdooStage) {
            return [];
        }

        if ($current->is(KnownStage::Done)) {
            return array_values(array_filter($ticket->stages, static fn (OdooStage $stage): bool => $stage->is(KnownStage::InProgress) && !$stage->isClosed() && !$stage->contactsCustomer));
        }

        if ($current->isClosed()) {
            return [];
        }

        $hasHandover = array_any($ticket->stages, static fn (OdooStage $stage): bool => $stage->is(KnownStage::Acceptance) || $stage->is(KnownStage::Waiting));

        return array_values(array_filter(
            $ticket->stages,
            static fn (OdooStage $stage): bool => $stage->id !== $current->id
                && !$stage->contactsCustomer
                && ($stage->is(KnownStage::Done) || (!$stage->isClosed() && (!$hasHandover || array_any(KnownStage::cases(), $stage->is(...))))),
        ));
    }

    /**
     * @return OdooStage|null null if the ticket is closed, or its team or project has no such stage
     */
    public function findClosing(OdooTicketStage $ticket): ?OdooStage
    {
        return array_find($this->findOptions($ticket), static fn (OdooStage $stage): bool => $stage->is(KnownStage::Done));
    }

    /**
     * @return list<KnownStage> what the AI of the workspace can propose, the user confirms it
     */
    public function findProposable(OdooTicketStage $ticket): array
    {
        return array_values(array_filter(KnownStage::cases(), fn (KnownStage $stage): bool => $this->findProposed($ticket, $stage) instanceof OdooStage));
    }

    /**
     * Closing and opening again are never an idea of the assistant.
     *
     * @return list<KnownStage>
     */
    public function findProposableByAssistant(OdooTicketStage $ticket): array
    {
        return true === $ticket->getCurrentStage()?->isClosed()
            ? []
            : array_values(array_filter($this->findProposable($ticket), static fn (KnownStage $stage): bool => KnownStage::Done !== $stage));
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

        $isPaused = array_any([KnownStage::Acceptance, KnownStage::Waiting, KnownStage::Done], $current->is(...));
        $isEarlier = array_search($current, $ticket->stages, true) < array_search($target, $ticket->stages, true);

        return $isPaused || $isEarlier ? $target : null;
    }
}
