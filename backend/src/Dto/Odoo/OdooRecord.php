<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

use App\Exception\Odoo\OdooRequestException;

/**
 * Typed access to a record of Odoo, which returns false for every empty field.
 */
final readonly class OdooRecord
{
    // Fits the 32-bit ids of Odoo.
    public const string ID_PATTERN = '[1-9]\d{0,8}';

    /**
     * @param array<array-key, mixed> $values
     */
    private function __construct(
        private array $values,
    ) {
    }

    /**
     * @return list<self>
     *
     * @throws OdooRequestException
     */
    public static function fromAnswer(mixed $answer): array
    {
        if (!\is_array($answer)) {
            throw new OdooRequestException('Odoo did not return a list of records.');
        }

        $records = [];

        foreach ($answer as $values) {
            if (!\is_array($values) || !\is_int($values['id'] ?? null)) {
                throw new OdooRequestException('Odoo returned a record without an id.');
            }

            $records[] = new self($values);
        }

        return $records;
    }

    public function getId(): int
    {
        return $this->getInt('id');
    }

    public function getInt(string $field): int
    {
        $value = $this->values[$field] ?? null;

        return \is_int($value) ? $value : 0;
    }

    public function getString(string $field): string
    {
        $value = $this->values[$field] ?? null;

        return \is_string($value) ? $value : '';
    }

    public function getBool(string $field): bool
    {
        return true === ($this->values[$field] ?? null);
    }

    /**
     * Odoo dates are UTC without a time zone.
     */
    public function getDate(string $field): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->getString($field), new \DateTimeZone('UTC'));
    }

    /**
     * A reference to another record, which Odoo returns as id and name.
     */
    public function getReference(string $field): ?OdooReference
    {
        $value = $this->values[$field] ?? null;

        if (!\is_array($value) || !\is_int($value[0] ?? null)) {
            return null;
        }

        return new OdooReference($value[0], \is_string($value[1] ?? null) ? $value[1] : '');
    }

    /**
     * @return list<int>
     */
    public function getIds(string $field): array
    {
        $value = $this->values[$field] ?? null;

        return \is_array($value) ? array_values(array_filter($value, \is_int(...))) : [];
    }
}
