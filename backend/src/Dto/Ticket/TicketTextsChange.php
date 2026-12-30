<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\TicketField;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The changed texts of a ticket, null for the ones that were not sent.
 */
final readonly class TicketTextsChange
{
    public function __construct(
        #[Assert\Valid]
        public ?TicketTextChange $title = null,
        #[Assert\Valid]
        public ?TicketTextChange $description = null,
        #[Assert\Valid]
        public ?TicketTextChange $internalDescription = null,
        // The user knows which formatting gets lost.
        public bool $acceptFormattingLoss = false,
    ) {
    }

    #[Assert\Callback]
    public function validateTitle(ExecutionContextInterface $context): void
    {
        if (!$this->title instanceof TicketTextChange) {
            return;
        }

        $length = mb_strlen(trim($this->title->text));

        if (0 === $length || $length > TicketDraftRequest::MAX_TITLE_LENGTH) {
            $context->buildViolation('The title is empty or too long.')->atPath('title.text')->addViolation();
        }
    }

    public function get(TicketField $field): ?TicketTextChange
    {
        return match ($field) {
            TicketField::Title => $this->title,
            TicketField::Description => $this->description,
            TicketField::InternalDescription => $this->internalDescription,
        };
    }
}
