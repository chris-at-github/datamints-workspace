<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\KnownStage;
use App\Enum\MessageKind;
use App\Repository\CustomerMessageRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A message to the customer. It is a draft until the user sends it, and a user has one of them per ticket.
 */
#[ORM\Entity(repositoryClass: CustomerMessageRepository::class)]
class CustomerMessage extends OutgoingMessage
{
    // Grows with every change, so nobody overwrites or sends a text they have not seen.
    #[ORM\Column]
    private int $version = 1;

    /** @var list<int> */
    // Chosen attachments of the ticket in Odoo.
    #[ORM\Column]
    private array $attachmentIds = [];

    // Of the AI, for after sending.
    #[ORM\Column(length: 16, nullable: true)]
    private ?KnownStage $proposedStage = null;

    // Of the call that created it, finds it if the assistant repeats the call.
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $assistantHash = null;

    // The version the assistant wrote last. The user has changed the message since if it is not the current one.
    #[ORM\Column(nullable: true)]
    private ?int $assistantVersion = null;

    /** @var array{text: string, attachmentIds: list<int>, proposedStage: string|null, byAssistant: bool}|null */
    // From before the last change of the assistant, null if there is nothing to undo.
    #[ORM\Column(nullable: true)]
    private ?array $previousState = null;

    public function getKind(): MessageKind
    {
        return MessageKind::CustomerMessage;
    }

    public function getLinkedAttachmentIds(): array
    {
        return $this->attachmentIds;
    }

    /**
     * @param list<int> $attachmentIds
     */
    public function linkAttachments(array $attachmentIds): void
    {
        $this->attachmentIds = $attachmentIds;
    }

    public function proposeStage(?KnownStage $stage): void
    {
        $this->proposedStage = $stage;
    }

    /**
     * @param list<int> $attachmentIds
     */
    public function change(string $text, array $attachmentIds): void
    {
        $this->changeText($text);
        $this->linkAttachments($attachmentIds);
        $this->raiseVersion();
    }

    public function markAsCreatedByAssistant(string $hash): void
    {
        $this->assistantHash = $hash;
        $this->assistantVersion = $this->version;
    }

    /**
     * Takes over a change of the assistant, which the user can undo.
     *
     * @param list<int> $attachmentIds
     */
    public function changeByAssistant(string $text, array $attachmentIds, ?KnownStage $proposedStage): void
    {
        $this->previousState = [
            'text' => $this->getText(),
            'attachmentIds' => $this->attachmentIds,
            'proposedStage' => $this->proposedStage?->value,
            'byAssistant' => $this->isLastChangedByAssistant(),
        ];
        $this->change($text, $attachmentIds);
        $this->proposeStage($proposedStage);
        $this->assistantVersion = $this->version;
    }

    /**
     * @return bool false if there is nothing to undo
     */
    public function undoAssistantChange(): bool
    {
        if (null === $this->previousState) {
            return false;
        }

        $previous = $this->previousState;
        $this->previousState = null;
        $this->change($previous['text'], $previous['attachmentIds']);
        $this->proposeStage(null === $previous['proposedStage'] ? null : KnownStage::from($previous['proposedStage']));
        $this->assistantVersion = $previous['byAssistant'] ? $this->version : null;

        return true;
    }

    public function confirm(int $odooMessageId, \DateTimeImmutable $now): void
    {
        parent::confirm($odooMessageId, $now);
        // Like the text, Odoo leads now.
        $this->previousState = null;
    }

    private function raiseVersion(): void
    {
        ++$this->version;
    }

    public function isUndoable(): bool
    {
        return null !== $this->previousState;
    }

    public function isLastChangedByAssistant(): bool
    {
        return $this->assistantVersion === $this->version;
    }

    public function getAssistantHash(): ?string
    {
        return $this->assistantHash;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getProposedStage(): ?KnownStage
    {
        return $this->proposedStage;
    }
}
