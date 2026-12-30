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
    ) {
    }
}
