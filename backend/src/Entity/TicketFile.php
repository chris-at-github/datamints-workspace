<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TicketFileState;
use App\Repository\TicketFileRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A file a user attached that is not in Odoo yet. It belongs to a draft or, once that exists, to a ticket,
 * or to a note or message that is not posted yet. The state is only used for files of a ticket, the others have their own.
 */
#[ORM\Entity(repositoryClass: TicketFileRepository::class)]
class TicketFile
{
    public const int NAME_LENGTH = 255;

    // Longer than the 30 seconds the client waits for an answer of Odoo.
    private const int TRANSFER_SECONDS = 60;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Only changed while the row is locked, so two requests cannot send the file twice.
    #[ORM\Column(length: 16)]
    private TicketFileState $state = TicketFileState::Waiting;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $transferStartedAt = null;

    // Odoo has the file, but shows it only with the note.
    #[ORM\Column(nullable: true)]
    private ?int $odooAttachmentId = null;

    // Only for a file Claude sent for a note, which finds it by this.
    #[ORM\OneToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?FileUpload $upload = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?TicketDraft $draft,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?Ticket $ticket,
        #[ORM\Column(length: self::NAME_LENGTH)]
        private string $name,
        #[ORM\Column(length: 255)]
        private string $mimeType,
        // In bytes.
        #[ORM\Column]
        private int $size,
        #[ORM\Column(length: 64)]
        private string $storageName,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?TicketNote $note = null,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?CustomerMessage $customerMessage = null,
    ) {
    }

    /**
     * The draft became this ticket.
     */
    public function moveToTicket(Ticket $ticket): void
    {
        $this->draft = null;
        $this->ticket = $ticket;
    }

    public function setUpload(?FileUpload $upload): void
    {
        $this->upload = $upload;
    }

    /**
     * A file without an owner waits for the note Claude writes with it.
     */
    public function setNote(?TicketNote $note): void
    {
        $this->note = $note;
    }

    /**
     * A transfer that did not finish in time is unclear, e.g. because the server was restarted.
     */
    public function getState(\DateTimeImmutable $now): TicketFileState
    {
        return TicketFileState::Transferring === $this->state && $now >= $this->getTransferEndsAt()
            ? TicketFileState::Unclear
            : $this->state;
    }

    /**
     * Until then Odoo may still be working on the note.
     */
    public function getTransferEndsAt(): ?\DateTimeImmutable
    {
        return $this->transferStartedAt?->modify(\sprintf('+%d seconds', self::TRANSFER_SECONDS));
    }

    /**
     * @param \DateTimeImmutable $startedAt in whole seconds, it identifies the attempt
     */
    public function startTransfer(\DateTimeImmutable $startedAt): void
    {
        $this->state = TicketFileState::Transferring;
        $this->transferStartedAt = $startedAt;
    }

    /**
     * Compared as stored: the database has no time zone.
     */
    public function isInTransfer(\DateTimeImmutable $startedAt): bool
    {
        return TicketFileState::Transferring === $this->state && $this->transferStartedAt?->format('Y-m-d H:i:s') === $startedAt->format('Y-m-d H:i:s');
    }

    /**
     * The file certainly did not arrive.
     */
    public function stopTransfer(): void
    {
        $this->state = TicketFileState::Waiting;
        $this->transferStartedAt = null;
    }

    public function markUnclear(): void
    {
        $this->state = TicketFileState::Unclear;
    }

    public function setOdooAttachmentId(?int $odooAttachmentId): void
    {
        $this->odooAttachmentId = $odooAttachmentId;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getDraft(): ?TicketDraft
    {
        return $this->draft;
    }

    public function getTicket(): ?Ticket
    {
        return $this->ticket;
    }

    /**
     * The note or message it will be sent with.
     */
    public function getMessage(): ?OutgoingMessage
    {
        return $this->note ?? $this->customerMessage;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getStorageName(): string
    {
        return $this->storageName;
    }

    public function getOdooAttachmentId(): ?int
    {
        return $this->odooAttachmentId;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
