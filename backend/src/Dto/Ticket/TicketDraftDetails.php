<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\TicketFile;
use App\Entity\TicketGroup;
use App\Enum\DraftEditor;
use App\Enum\TicketDraftState;

final readonly class TicketDraftDetails
{
    /**
     * @param list<WaitingFile> $files
     */
    public function __construct(
        public int $id,
        public TicketDraftState $state,
        public string $title,
        public string $rawText,
        // Markdown.
        public string $description,
        public string $internalDescription,
        public bool $includeRawText,
        // Whether the ticket is released for Claude once it exists.
        public bool $releaseTicket,
        public ?DraftGroup $target,
        // The parent task of a subtask, which has no target of its own.
        public ?TicketReference $parent,
        public bool $archived,
        public \DateTimeImmutable $lastActivityAt,
        // From when an unclear draft can be opened again.
        public ?\DateTimeImmutable $reopenableAt,
        // The created ticket.
        public ?TicketReference $ticket,
        public array $files,
        public string $aiFeedback,
        // Whose last change can be undone.
        public ?DraftEditor $undoable,
        public bool $byAssistant,
        // Needed to change the draft.
        public int $version,
    ) {
    }

    /**
     * @param list<TicketFile> $files
     */
    public static function fromDraft(TicketDraft $draft, array $files, \DateTimeImmutable $now): self
    {
        $state = $draft->getState($now);

        return new self(
            (int) $draft->getId(),
            $state,
            $draft->getTitle(),
            $draft->getRawText(),
            $draft->getDescription(),
            $draft->getInternalDescription(),
            $draft->includesRawText(),
            $draft->releasesTicket(),
            $draft->getTargetGroup() instanceof TicketGroup ? DraftGroup::fromGroup($draft->getTargetGroup()) : null,
            $draft->getParent() instanceof Ticket ? TicketReference::fromTicket($draft->getParent()) : null,
            $draft->isArchived(),
            $draft->getLastActivityAt(),
            TicketDraftState::Unclear === $state ? $draft->getCreationEndsAt() : null,
            $draft->getTicket() instanceof Ticket ? TicketReference::fromTicket($draft->getTicket()) : null,
            array_map(static fn (TicketFile $file): WaitingFile => WaitingFile::fromFile($file, $now), $files),
            $draft->getAiFeedback(),
            $draft->getUndoableEditor(),
            $draft->isWrittenByClaude(),
            $draft->getVersion(),
        );
    }
}
