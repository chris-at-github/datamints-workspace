<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GroupUsageRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A team or project a user pinned or opened in the ticket finder.
 */
#[ORM\Entity(repositoryClass: GroupUsageRepository::class)]
#[ORM\UniqueConstraint(fields: ['user', 'ticketGroup'])]
class GroupUsage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private bool $pinned = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private TicketGroup $ticketGroup,
    ) {
    }

    public function setPinned(bool $pinned): void
    {
        $this->pinned = $pinned;
    }

    public function markUsed(\DateTimeImmutable $now): void
    {
        $this->lastUsedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTicketGroup(): TicketGroup
    {
        return $this->ticketGroup;
    }

    public function isPinned(): bool
    {
        return $this->pinned;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }
}
