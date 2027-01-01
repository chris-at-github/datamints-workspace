<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

use App\Enum\KnownStage;

/**
 * A stage of a helpdesk team or project.
 */
final readonly class OdooStage
{
    // Not folded in every project.
    private const array CLOSED_NAMES = ['erledigt', 'storniert', 'archiv'];

    public function __construct(
        public int $id,
        public string $name,
        public bool $isFolded = false,
        // Odoo sends the customer an email or SMS when a ticket gets there.
        public bool $contactsCustomer = false,
    ) {
    }

    public function isClosed(): bool
    {
        return $this->isFolded || \in_array(self::normalize($this->name), self::CLOSED_NAMES, true);
    }

    public function is(KnownStage $stage): bool
    {
        return self::normalize($this->name) === self::normalize($stage->getOdooName());
    }

    /**
     * Without case and emojis, "🔵 In Bearbeitung" is "in bearbeitung".
     */
    private static function normalize(string $name): string
    {
        $words = (string) preg_replace('~[^\p{L}\p{N}\s]+~u', '', $name);

        return mb_strtolower(trim((string) preg_replace('~\s+~u', ' ', $words)));
    }
}
