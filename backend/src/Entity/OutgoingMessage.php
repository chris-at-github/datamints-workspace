<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MessageKind;
use App\Enum\OutgoingState;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Something a user wrote in the workspace that Odoo must get at most once. Odoo leads once it has it, then only its id
 * stays here.
 */
#[ORM\MappedSuperclass]
abstract class OutgoingMessage
{
    // Longer than the 30 seconds the client waits for an answer of Odoo.
    private const int POSTING_SECONDS = 60;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Only changed while the row is locked, so two requests cannot post it twice.
    #[ORM\Column(length: 16)]
    private OutgoingState $state = OutgoingState::Waiting;

    // Identifies the attempt.
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $postingStartedAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $odooMessageId = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $postedAt = null;

    // The stage the ticket gets afterwards, until that was tried. It has to survive a lost answer.
    #[ORM\Column(nullable: true)]
    private ?int $targetStageId = null;

    // The stage of the ticket when the user chose the other one.
    #[ORM\Column(nullable: true)]
    private ?int $seenStageId = null;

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
        // The Message-Id Odoo gets with it. It finds the message again if the answer of Odoo is lost.
        #[ORM\Column(length: 128, unique: true)]
        private string $messageKey,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
    }

    abstract public function getKind(): MessageKind;

    /**
     * @return list<int> attachments that are already on the ticket in Odoo
     */
    public function getLinkedAttachmentIds(): array
    {
        return [];
    }

    public function changeText(string $text): void
    {
        $this->text = $text;
    }

    public function chooseStage(?int $targetStageId, ?int $seenStageId): void
    {
        $this->targetStageId = $targetStageId;
        $this->seenStageId = $seenStageId;
    }

    /**
     * Posting that did not finish in time is unclear, e.g. because the server was restarted.
     */
    public function getState(\DateTimeImmutable $now): OutgoingState
    {
        return OutgoingState::Posting === $this->state && $now >= $this->getPostingEndsAt() ? OutgoingState::Unclear : $this->state;
    }

    /**
     * Until then Odoo may still be working on it.
     */
    public function mayBePosting(\DateTimeImmutable $now): bool
    {
        return \in_array($this->state, [OutgoingState::Posting, OutgoingState::Unclear], true) && $now < $this->getPostingEndsAt();
    }

    /**
     * @param \DateTimeImmutable $startedAt in whole seconds, it identifies the attempt
     */
    public function startPosting(\DateTimeImmutable $startedAt): void
    {
        $this->state = OutgoingState::Posting;
        $this->postingStartedAt = $startedAt;
    }

    /**
     * Compared as stored: the database has no time zone.
     */
    public function isInPosting(\DateTimeImmutable $startedAt): bool
    {
        return OutgoingState::Posting === $this->state && $this->postingStartedAt?->format('Y-m-d H:i:s') === $startedAt->format('Y-m-d H:i:s');
    }

    /**
     * It certainly did not arrive.
     */
    public function stopPosting(): void
    {
        $this->state = OutgoingState::Waiting;
        $this->postingStartedAt = null;
    }

    public function markUnclear(): void
    {
        $this->state = OutgoingState::Unclear;
    }

    public function confirm(int $odooMessageId, \DateTimeImmutable $now): void
    {
        $this->postedAt = $now;
        $this->state = OutgoingState::Posted;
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

    public function getTargetStageId(): ?int
    {
        return $this->targetStageId;
    }

    public function getSeenStageId(): ?int
    {
        return $this->seenStageId;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPostingEndsAt(): ?\DateTimeImmutable
    {
        return $this->postingStartedAt?->modify(\sprintf('+%d seconds', self::POSTING_SECONDS));
    }
}
