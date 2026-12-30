<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use App\Enum\OdooKeyStatus;

final readonly class UserProfile
{
    public function __construct(
        public ?int $id,
        public string $name,
        public ?string $email,
        public ?string $language,
        public ?string $timeZone,
        public OdooKeyStatus $odooKeyStatus,
        // False if this instance may only read from Odoo.
        public bool $odooWritingEnabled,
    ) {
    }

    public static function fromUser(User $user, bool $isWritingEnabled): self
    {
        return new self($user->getId(), $user->getName(), $user->getEmail(), $user->getLanguage(), $user->getTimeZone(), $user->getOdooKeyStatus(), $isWritingEnabled);
    }
}
