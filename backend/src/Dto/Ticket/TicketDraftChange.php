<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The changed values of a draft, null for the ones that were not sent.
 */
final readonly class TicketDraftChange
{
    public function __construct(
        #[Assert\Length(max: TicketDraftRequest::MAX_TITLE_LENGTH)]
        public ?string $title = null,
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public ?string $description = null,
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public ?string $internalDescription = null,
        public ?bool $includeRawText = null,
        public ?bool $releaseTicket = null,
        #[Assert\Valid]
        public ?TicketDraftTarget $target = null,
        public ?bool $archived = null,
        // Of the draft that was read.
        public ?int $version = null,
    ) {
    }

    #[Assert\IsTrue(message: 'The version of the draft is missing.')]
    public function isVersionGiven(): bool
    {
        return null !== $this->version || $this->isOnlyArchiving();
    }

    /**
     * Loses no text, so it does not matter which version was read.
     */
    private function isOnlyArchiving(): bool
    {
        return [] === array_filter(
            [$this->title, $this->description, $this->internalDescription, $this->includeRawText, $this->releaseTicket, $this->target],
            static fn (mixed $value): bool => null !== $value,
        );
    }
}
