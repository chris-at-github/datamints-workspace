<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\McpCallRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A call of the Claude of a user for a ticket, without anything Claude has read.
 */
#[ORM\Entity(repositoryClass: McpCallRepository::class)]
#[ORM\Index(fields: ['createdAt'])]
class McpCall
{
    public const string OK = 'ok';

    // A writing call that has not ended, or never did because of a crash.
    public const string STARTED = 'started';

    private const int MAX_LENGTH = 64;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Empty as long as the call did not lead to one ticket, e.g. without a release.
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Ticket $ticket = null;

    // Stays when the draft became the ticket above.
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?TicketDraft $draft = null;

    // As Claude wrote it, or "draft" with the id.
    #[ORM\Column(length: self::MAX_LENGTH)]
    private string $number;

    // "ok", the answer to a request or the code of an error.
    #[ORM\Column(length: self::MAX_LENGTH)]
    private string $result = self::OK;

    /** @var list<string> */
    // The changed fields or the number of a new subtask, never a text.
    #[ORM\Column]
    private array $details = [];

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: self::MAX_LENGTH)]
        private string $tool,
        string $number,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        // Claude can send any text.
        $this->number = mb_substr($number, 0, self::MAX_LENGTH);
    }

    public function setTicket(Ticket $ticket): void
    {
        $this->ticket = $ticket;
    }

    public function setDraft(TicketDraft $draft): void
    {
        $this->draft = $draft;
    }

    public function setResult(string $result): void
    {
        $this->result = $result;
    }

    /**
     * @param list<string> $details
     */
    public function setDetails(array $details): void
    {
        $this->details = $details;
    }

    /**
     * @return list<string>
     */
    public function getDetails(): array
    {
        return $this->details;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTicket(): ?Ticket
    {
        return $this->ticket;
    }

    public function getDraft(): ?TicketDraft
    {
        return $this->draft;
    }

    public function getTool(): string
    {
        return $this->tool;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getResult(): string
    {
        return $this->result;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
