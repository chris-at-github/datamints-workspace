<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

use App\Enum\TicketField;

/**
 * The texts of a ticket exactly as Odoo stores them, the descriptions as HTML.
 */
final readonly class OdooTicketTexts
{
    /**
     * @param array<string, string> $values by the values of TicketField
     */
    private function __construct(
        private array $values,
    ) {
    }

    public static function fromRecord(OdooRecord $record): self
    {
        $values = [];

        foreach (TicketField::cases() as $field) {
            $values[$field->value] = $record->getString($field->getOdooField());
        }

        return new self($values);
    }

    public function get(TicketField $field): string
    {
        return $this->values[$field->value];
    }

    /**
     * Identifies the version of a text. Whoever changes it names the version they have seen.
     */
    public function getHash(TicketField $field): string
    {
        return hash('sha256', $this->get($field));
    }
}
