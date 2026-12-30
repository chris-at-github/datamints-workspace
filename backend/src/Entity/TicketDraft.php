<?php

declare(strict_types=1);

namespace App\Entity;

use App\Dto\Ticket\PreparedTexts;
use App\Dto\Ticket\TicketDraftChange;
use App\Dto\Ticket\TicketDraftTexts;
use App\Enum\TicketDraftState;
use App\Enum\TicketType;
use App\Repository\TicketDraftRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A ticket a user prepares before it exists in Odoo. Afterwards it only keeps the raw text for its author.
 */
#[ORM\Entity(repositoryClass: TicketDraftRepository::class)]
class TicketDraft
{
    // Longer than the 30 seconds the client waits for an answer of Odoo.
    public const int CREATION_SECONDS = 60;

    // MEDIUMTEXT, a TEXT column would only hold 64 KB.
    private const int TEXT_LENGTH = 1_000_000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Markdown, like the internal description.
    #[ORM\Column(type: Types::TEXT, length: self::TEXT_LENGTH)]
    private string $description;

    #[ORM\Column(type: Types::TEXT, length: self::TEXT_LENGTH)]
    private string $internalDescription = '';

    #[ORM\Column]
    private bool $includeRawText = false;

    // Whether the ticket is released for the Claude of the user once it exists.
    #[ORM\Column]
    private bool $releaseTicket = true;

    // Notes of the AI for the author, never sent to Odoo.
    #[ORM\Column(type: Types::TEXT, length: self::TEXT_LENGTH)]
    private string $aiFeedback = '';

    /** @var array{title: string, description: string, internalDescription: string, feedback: string}|null */
    // From before the last AI run, null if there is nothing to undo.
    #[ORM\Column(nullable: true)]
    private ?array $previousTexts = null;

    // Whether a text was changed by hand since the last AI run. An undo would lose the change.
    #[ORM\Column]
    private bool $changedSinceAi = false;

    // Not used for a subtask, it belongs to the project of its parent.
    #[ORM\ManyToOne]
    private ?TicketGroup $targetGroup = null;

    // Only changed within a TicketDraftLock, so two requests cannot create the ticket twice.
    #[ORM\Column(length: 16)]
    private TicketDraftState $state = TicketDraftState::Open;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $creationStartedAt = null;

    // Known before the ticket itself, which has to be read from Odoo first.
    #[ORM\Column(nullable: true)]
    private ?int $odooId = null;

    #[ORM\ManyToOne]
    private ?Ticket $ticket = null;

    #[ORM\Column]
    private bool $byClaude = false;

    #[ORM\Column]
    private \DateTimeImmutable $lastActivityAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(type: Types::TEXT)]
        private string $title,
        #[ORM\Column(type: Types::TEXT, length: self::TEXT_LENGTH)]
        private string $rawText,
        // The parent task of a subtask.
        #[ORM\ManyToOne]
        private ?Ticket $parent,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->description = $rawText;
        $this->lastActivityAt = $createdAt;
    }

    /**
     * Takes over the values that were sent. Archiving is no activity.
     */
    public function change(TicketDraftChange $change, ?TicketGroup $targetGroup, \DateTimeImmutable $now): void
    {
        $before = $this->getTexts();
        $this->title = $change->title ?? $this->title;
        $this->description = $change->description ?? $this->description;
        $this->internalDescription = $change->internalDescription ?? $this->internalDescription;
        $this->changedSinceAi = $this->changedSinceAi || (null !== $this->previousTexts && !$this->getTexts()->equals($before));
        $this->includeRawText = $change->includeRawText ?? $this->includeRawText;
        $this->releaseTicket = $change->releaseTicket ?? $this->releaseTicket;
        $this->targetGroup = $targetGroup ?? $this->targetGroup;

        if (true === $change->archived) {
            $this->archivedAt ??= $now;
        } else {
            $this->lastActivityAt = $now;
        }

        if (false === $change->archived) {
            $this->archivedAt = null;
        }
    }

    /**
     * Takes over the texts of the AI and keeps the current ones for an undo.
     */
    public function prepare(PreparedTexts $prepared, \DateTimeImmutable $now): void
    {
        $this->previousTexts = [
            'title' => $this->title,
            'description' => $this->description,
            'internalDescription' => $this->internalDescription,
            'feedback' => $this->aiFeedback,
        ];
        $this->title = $prepared->texts->title;
        $this->description = $prepared->texts->description;
        $this->internalDescription = $prepared->texts->internalDescription;
        $this->aiFeedback = $prepared->feedback;
        $this->changedSinceAi = false;
        $this->lastActivityAt = $now;
    }

    /**
     * @return bool false if there is nothing to undo
     */
    public function undoPreparation(\DateTimeImmutable $now): bool
    {
        if (null === $this->previousTexts) {
            return false;
        }

        $this->title = $this->previousTexts['title'];
        $this->description = $this->previousTexts['description'];
        $this->internalDescription = $this->previousTexts['internalDescription'];
        $this->aiFeedback = $this->previousTexts['feedback'];
        $this->previousTexts = null;
        $this->changedSinceAi = false;
        $this->lastActivityAt = $now;

        return true;
    }

    /**
     * A creation that did not finish in time is unclear, e.g. because the server was restarted.
     */
    public function getState(\DateTimeImmutable $now): TicketDraftState
    {
        return TicketDraftState::Creating === $this->state && $now >= $this->getCreationEndsAt()
            ? TicketDraftState::Unclear
            : $this->state;
    }

    /**
     * Until then Odoo may still be working on the ticket.
     */
    public function getCreationEndsAt(): ?\DateTimeImmutable
    {
        return $this->creationStartedAt?->modify(\sprintf('+%d seconds', self::CREATION_SECONDS));
    }

    public function getTargetType(): ?TicketType
    {
        return $this->parent instanceof Ticket ? TicketType::Project : $this->targetGroup?->getType();
    }

    /**
     * @return \DateTimeImmutable the start time, which identifies the attempt
     */
    public function startCreation(\DateTimeImmutable $now): \DateTimeImmutable
    {
        $this->state = TicketDraftState::Creating;
        // The database stores whole seconds.
        $this->creationStartedAt = $now->setMicrosecond(0);

        return $this->creationStartedAt;
    }

    /**
     * Whether the attempt that started then still decides about the draft. The state alone is not enough, a later attempt
     * has the same. Compared as stored: the database has no time zone, so an hour that repeats when the clocks change would
     * be read back as another time.
     */
    public function isInAttempt(\DateTimeImmutable $startedAt): bool
    {
        return TicketDraftState::Creating === $this->state && $this->creationStartedAt?->format('Y-m-d H:i:s') === $startedAt->format('Y-m-d H:i:s');
    }

    public function markUnclear(): void
    {
        $this->state = TicketDraftState::Unclear;
    }

    public function reopen(): void
    {
        $this->state = TicketDraftState::Open;
        $this->creationStartedAt = null;
    }

    public function completeCreation(int $odooId): void
    {
        $this->state = TicketDraftState::Created;
        $this->odooId = $odooId;
    }

    public function setTicket(Ticket $ticket): void
    {
        $this->ticket = $ticket;
    }

    public function recordActivity(\DateTimeImmutable $now): void
    {
        $this->lastActivityAt = $now;
    }

    public function markAsWrittenByClaude(): void
    {
        $this->byClaude = true;
    }

    public function isWrittenByClaude(): bool
    {
        return $this->byClaude;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getRawText(): string
    {
        return $this->rawText;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getInternalDescription(): string
    {
        return $this->internalDescription;
    }

    public function getTexts(): TicketDraftTexts
    {
        return new TicketDraftTexts($this->title, $this->description, $this->internalDescription);
    }

    public function getAiFeedback(): string
    {
        return $this->aiFeedback;
    }

    public function canUndoPreparation(): bool
    {
        return null !== $this->previousTexts;
    }

    public function isChangedSinceAi(): bool
    {
        return $this->changedSinceAi;
    }

    public function includesRawText(): bool
    {
        return $this->includeRawText;
    }

    public function releasesTicket(): bool
    {
        return $this->releaseTicket;
    }

    public function getTargetGroup(): ?TicketGroup
    {
        return $this->targetGroup;
    }

    public function getParent(): ?Ticket
    {
        return $this->parent;
    }

    public function getCreationStartedAt(): ?\DateTimeImmutable
    {
        return $this->creationStartedAt;
    }

    public function getOdooId(): ?int
    {
        return $this->odooId;
    }

    public function getTicket(): ?Ticket
    {
        return $this->ticket;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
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
