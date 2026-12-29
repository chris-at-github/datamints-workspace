<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TicketEntryRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A ticket in the list of a user.
 */
#[ORM\Entity(repositoryClass: TicketEntryRepository::class)]
#[ORM\UniqueConstraint(fields: ['user', 'ticket'])]
class TicketEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // What the user did in the workspace, changes in Odoo do not count.
    #[ORM\Column]
    private \DateTimeImmutable $lastActivityAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Ticket $ticket,
        #[ORM\Column]
        private \DateTimeImmutable $addedAt,
    ) {
        $this->lastActivityAt = $addedAt;
    }

    public function archive(\DateTimeImmutable $now): void
    {
        $this->archivedAt ??= $now;
    }

    public function restore(\DateTimeImmutable $now): void
    {
        if ($this->isArchived()) {
            $this->archivedAt = null;
            $this->lastActivityAt = $now;
        }
    }

    public function recordActivity(\DateTimeImmutable $now): void
    {
        $this->lastActivityAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTicket(): Ticket
    {
        return $this->ticket;
    }

    public function getAddedAt(): \DateTimeImmutable
    {
        return $this->addedAt;
    }

    public function getLastActivityAt(): \DateTimeImmutable
    {
        return $this->lastActivityAt;
    }

    public function isArchived(): bool
    {
        return $this->archivedAt instanceof \DateTimeImmutable;
    }
}
