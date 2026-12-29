<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

use App\Enum\TicketType;

/**
 * A helpdesk ticket or project task as Odoo returned it.
 */
final readonly class OdooTicket
{
    public function __construct(
        public TicketType $type,
        public int $odooId,
        public string $number,
        public string $title,
        public string $stage,
        // Helpdesk team or project.
        public ?OdooReference $group,
        public ?OdooReference $parent,
        public \DateTimeImmutable $changedAt,
    ) {
    }

    public static function fromRecord(TicketType $type, OdooRecord $record): self
    {
        return new self(
            $type,
            $record->getId(),
            // A task has no number of its own, Odoo shows the record id. The number of a helpdesk ticket can differ from it.
            TicketType::Helpdesk === $type ? $record->getString('ticket_ref') : (string) $record->getId(),
            $record->getString('name'),
            $record->getReference('stage_id')->name ?? '',
            $record->getReference($type->getGroupField()),
            $record->getReference('parent_id'),
            $record->getDate('write_date'),
        );
    }
}
