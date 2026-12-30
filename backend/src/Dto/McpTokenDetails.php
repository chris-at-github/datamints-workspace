<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\McpToken;

final readonly class McpTokenDetails
{
    public function __construct(
        public bool $exists,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $lastUsedAt = null,
    ) {
    }

    public static function fromToken(?McpToken $token): self
    {
        return $token instanceof McpToken ? new self(true, $token->getCreatedAt(), $token->getLastUsedAt()) : new self(false);
    }
}
