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

    public function getKind(): MessageKind
    {
        return MessageKind::CustomerMessage;
    }

    public function getLinkedAttachmentIds(): array
    {
        return $this->attachmentIds;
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
        $this->attachmentIds = $attachmentIds;
        $this->raiseVersion();
    }

    public function raiseVersion(): void
    {
        ++$this->version;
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
