<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class MarkdownPreviewRequest
{
    public function __construct(
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public string $markdown,
    ) {
    }
}
