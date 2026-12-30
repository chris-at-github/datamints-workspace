<?php

declare(strict_types=1);

namespace App\Entity;

use App\Dto\Ticket\TicketReference;
use App\Enum\TicketType;
use App\Repository\ReleaseRequestRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Claude asks a user to release the ticket with a number. An answered one is deleted, a rejected one stays until it expires.
 */
#[ORM\Entity(repositoryClass: ReleaseRequestRepository::class)]
#[ORM\UniqueConstraint(fields: ['user', 'number'])]
class ReleaseRequest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var list<array{type: string, id: int, title: string, group: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $candidates;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $rejectedAt = null;

    /**
     * @param list<TicketReference> $candidates
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 64)]
        private string $number,
        array $candidates,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->setCandidates($candidates);
    }

    /**
     * @param list<TicketReference> $candidates a helpdesk ticket and a task can share a number
     */
    public function setCandidates(array $candidates): void
    {
        $this->candidates = array_map(
            static fn (TicketReference $ticket): array => ['type' => $ticket->type->value, 'id' => $ticket->id, 'title' => $ticket->title, 'group' => $ticket->group],
            $candidates,
        );
    }

    public function reject(\DateTimeImmutable $now): void
    {
        $this->rejectedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    /**
     * @return list<TicketReference>
     */
    public function getCandidates(): array
    {
        return array_map(
            fn (array $candidate): TicketReference => new TicketReference(TicketType::from($candidate['type']), $candidate['id'], $this->number, $candidate['title'], $candidate['group']),
            $this->candidates,
        );
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isRejected(): bool
    {
        return $this->rejectedAt instanceof \DateTimeImmutable;
    }
}
