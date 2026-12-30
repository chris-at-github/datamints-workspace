<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\McpTokenRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * The token Claude Code signs in with for a user. Only its hash is stored.
 */
#[ORM\Entity(repositoryClass: McpTokenRepository::class)]
class McpToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    public function __construct(
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 64, unique: true)]
        private string $hash,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function replace(string $hash, \DateTimeImmutable $now): void
    {
        $this->hash = $hash;
        $this->createdAt = $now;
        $this->lastUsedAt = null;
    }

    /**
     * @return bool false if the last use was only a moment ago, so not every call has to be stored
     */
    public function recordUse(\DateTimeImmutable $now): bool
    {
        if ($this->lastUsedAt instanceof \DateTimeImmutable && $this->lastUsedAt > $now->modify('-1 minute')) {
            return false;
        }

        $this->lastUsedAt = $now;

        return true;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }
}
