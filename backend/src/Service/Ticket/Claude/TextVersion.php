<?php

declare(strict_types=1);

namespace App\Service\Ticket\Claude;

/**
 * The version of a text as Claude passes it on: the beginning of its hash, which is shorter to repeat.
 */
final readonly class TextVersion
{
    private const int LENGTH = 12;

    public static function fromHash(string $hash): string
    {
        return substr($hash, 0, self::LENGTH);
    }

    public static function isOf(string $version, string $hash): bool
    {
        return hash_equals(self::fromHash($hash), trim($version));
    }
}
