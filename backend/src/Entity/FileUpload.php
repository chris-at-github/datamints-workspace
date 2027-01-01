<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\FileUploadRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * An address Claude Code sends one file to, for a draft, a message to the customer or a note to a ticket.
 */
#[ORM\Entity(repositoryClass: FileUploadRepository::class)]
class FileUpload
{
    public const string LIFETIME = '10 minutes';

    // How long a file waits for its note.
    public const string FILE_LIFETIME = '1 hour';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Only changed while the row is locked, so the address takes one file.
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $usedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?TicketDraft $draft,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?Ticket $ticket,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?CustomerMessage $customerMessage,
        #[ORM\Column(length: 64, unique: true)]
        private string $tokenHash,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function use(\DateTimeImmutable $now): void
    {
        $this->usedAt = $now;
    }

    /**
     * The file was refused, another one can be sent.
     */
    public function reopen(): void
    {
        $this->usedAt = null;
    }

    public function isUsed(): bool
    {
        return $this->usedAt instanceof \DateTimeImmutable;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getDraft(): ?TicketDraft
    {
        return $this->draft;
    }

    public function getTicket(): ?Ticket
    {
        return $this->ticket;
    }

    public function getCustomerMessage(): ?CustomerMessage
    {
        return $this->customerMessage;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->createdAt->modify('+'.self::LIFETIME);
    }
}
