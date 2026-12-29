<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TicketFavoriteRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A ticket a user marked in the ticket finder.
 */
#[ORM\Entity(repositoryClass: TicketFavoriteRepository::class)]
#[ORM\UniqueConstraint(fields: ['user', 'ticket'])]
class TicketFavorite
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Ticket $ticket,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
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

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
