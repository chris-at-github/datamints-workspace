<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Dto\Odoo\OdooReference;
use App\Dto\Odoo\OdooTicket;

/**
 * The parent or a subtask of a project task.
 */
final readonly class RelatedTicket
{
    public function __construct(
        public int $id,
        public string $number,
        public string $title,
        // Unknown for a parent.
        public ?string $stage,
    ) {
    }

    public static function fromSubtask(OdooTicket $ticket): self
    {
        return new self($ticket->odooId, $ticket->number, $ticket->title, $ticket->stage);
    }

    public static function fromParent(OdooReference $parent): self
    {
        return new self($parent->id, (string) $parent->id, $parent->name, null);
    }
}
