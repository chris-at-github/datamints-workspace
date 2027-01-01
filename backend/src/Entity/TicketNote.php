<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MessageKind;
use App\Repository\TicketNoteRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * An internal note a user wrote in the workspace.
 */
#[ORM\Entity(repositoryClass: TicketNoteRepository::class)]
class TicketNote extends OutgoingMessage
{
    // Only for a note Claude wrote: the hash of its text, which finds the note if Claude sends it again.
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $assistantTextHash = null;

    /** @var list<int> */
    // Ids of the uploads Claude sent with it. The files themselves are gone once the note is posted.
    #[ORM\Column]
    private array $assistantFiles = [];

    // The stage Claude sent with it. The target stage is forgotten once it was tried.
    #[ORM\Column(nullable: true)]
    private ?int $assistantStageId = null;

    public function getKind(): MessageKind
    {
        return MessageKind::Note;
    }

    /**
     * @param list<int> $files ids of the uploads
     */
    public function markAsWrittenByClaude(string $textHash, array $files, ?int $stageId): void
    {
        $this->assistantStageId = $stageId;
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

    public function getAssistantStageId(): ?int
    {
        return $this->assistantStageId;
    }

    public function getAssistantTextHash(): ?string
    {
        return $this->assistantTextHash;
    }
}
