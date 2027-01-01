<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

/**
 * Where a ticket stands, with all stages of its team or project.
 */
final readonly class OdooTicketStage
{
    /**
     * @param list<OdooStage> $stages in the order of Odoo
     */
    public function __construct(
        public ?OdooReference $current,
        public array $stages,
        // In percent.
        public int $completion,
    ) {
    }

    /**
     * @return OdooStage|null null if the ticket has no stage, or one its team or project does not have
     */
    public function getCurrentStage(): ?OdooStage
    {
        return array_find($this->stages, fn (OdooStage $stage): bool => $stage->id === $this->current?->id);
    }
}
