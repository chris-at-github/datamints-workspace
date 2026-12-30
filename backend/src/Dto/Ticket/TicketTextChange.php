<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * A new text and the version it is based on.
 */
final readonly class TicketTextChange
{
    public function __construct(
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public string $text,
        #[Assert\NotBlank]
        public string $hash,
    ) {
    }
}
