<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TicketNoteState;
use App\Repository\TicketNoteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An internal note a user wrote in the workspace. Odoo leads once it has the note, then only its id stays here.
 */
#[ORM\Entity(repositoryClass: TicketNoteRepository::class)]
class TicketNote
{
    // Longer than the 30 seconds the client waits for an answer of Odoo.
    private const int POSTING_SECONDS = 60;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Only changed while the row is locked, so two requests cannot post the note twice.
    #[ORM\Column(length: 16)]
    private TicketNoteState $state = TicketNoteState::Waiting;

    // Identifies the attempt.
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $postingStartedAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $odooMessageId = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $postedAt = null;

    // Only for a note Claude wrote: the hash of its text, which finds the note if Claude sends it again.
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $assistantTextHash = null;

    /** @var list<int> */
    // Ids of the uploads Claude sent with it. The files themselves are gone once the note is posted.
    #[ORM\Column]
    private array $assistantFiles = [];

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Ticket $ticket,
        // Markdown.
        #[ORM\Column(type: Types::TEXT, length: 16_777_215)]
        private string $text,
        // The Message-Id Odoo gets with the note. It finds the note again if the answer of Odoo is lost.
        #[ORM\Column(length: 128, unique: true)]
        private string $messageKey,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param list<int> $files ids of the uploads
     */
    public function markAsWrittenByClaude(string $textHash, array $files): void
    {
        $this->assistantFiles = $files;
        $this->assistantTextHash = $textHash;
    }

    public function isWrittenByClaude(): bool
    {
        return null !== $this->assistantTextHash;
    }

    /**
     * @return list<int>
     */
    public function getAssistantFiles(): array
    {
        return $this->assistantFiles;
    }

    public function getAssistantTextHash(): ?string
    {
        return $this->assistantTextHash;
    }

    public function changeText(string $text): void
    {
        $this->text = $text;
    }

    /**
     * Posting that did not finish in time is unclear, e.g. because the server was restarted.
     */
    public function getState(\DateTimeImmutable $now): TicketNoteState
    {
        return TicketNoteState::Posting === $this->state && $now >= $this->getPostingEndsAt() ? TicketNoteState::Unclear : $this->state;
    }

    /**
     * Until then Odoo may still be working on the note.
     */
    public function mayBePosting(\DateTimeImmutable $now): bool
    {
        return \in_array($this->state, [TicketNoteState::Posting, TicketNoteState::Unclear], true) && $now < $this->getPostingEndsAt();
    }

    /**
     * @param \DateTimeImmutable $startedAt in whole seconds, it identifies the attempt
     */
    public function startPosting(\DateTimeImmutable $startedAt): void
    {
        $this->state = TicketNoteState::Posting;
        $this->postingStartedAt = $startedAt;
    }

    /**
     * Compared as stored: the database has no time zone.
     */
    public function isInPosting(\DateTimeImmutable $startedAt): bool
    {
        return TicketNoteState::Posting === $this->state && $this->postingStartedAt?->format('Y-m-d H:i:s') === $startedAt->format('Y-m-d H:i:s');
    }

    /**
     * The note certainly did not arrive.
     */
    public function stopPosting(): void
    {
        $this->state = TicketNoteState::Waiting;
        $this->postingStartedAt = null;
    }

    public function markUnclear(): void
    {
        $this->state = TicketNoteState::Unclear;
    }

    public function confirm(int $odooMessageId, \DateTimeImmutable $now): void
    {
        $this->postedAt = $now;
        $this->state = TicketNoteState::Posted;
        $this->postingStartedAt = null;
        $this->odooMessageId = $odooMessageId;
        $this->text = '';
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

    public function getText(): string
    {
        return $this->text;
    }

    public function getMessageKey(): string
    {
        return $this->messageKey;
    }

    public function getOdooMessageId(): ?int
    {
        return $this->odooMessageId;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    private function getPostingEndsAt(): ?\DateTimeImmutable
    {
        return $this->postingStartedAt?->modify(\sprintf('+%d seconds', self::POSTING_SECONDS));
    }
}
