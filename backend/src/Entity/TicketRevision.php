<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TicketField;
use App\Repository\TicketRevisionRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * The texts of a ticket from before a change, so it can be taken back for a day.
 */
#[ORM\Entity(repositoryClass: TicketRevisionRepository::class)]
#[ORM\Index(fields: ['createdAt'])]
class TicketRevision
{
    public const string LIFETIME = '1 day';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var array<string, string> */
    // Empty until Odoo confirmed the change.
    #[ORM\Column]
    private array $writtenHashes = [];

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Ticket $ticket,
        /** @var array<string, string> */
        // Only the changed fields, exactly as Odoo had them.
        #[ORM\Column]
        private array $previousValues,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param array<string, string> $writtenHashes
     */
    public function confirm(array $writtenHashes): void
    {
        $this->writtenHashes = $writtenHashes;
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

    /**
     * @return list<TicketField>
     */
    public function getFields(): array
    {
        return array_values(array_filter(TicketField::cases(), fn (TicketField $field): bool => isset($this->previousValues[$field->value])));
    }

    public function getPreviousValue(TicketField $field): string
    {
        return $this->previousValues[$field->value] ?? '';
    }

    public function getWrittenHash(TicketField $field): ?string
    {
        return $this->writtenHashes[$field->value] ?? null;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
