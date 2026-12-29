<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * A new draft. With a parent task it becomes a subtask.
 */
final readonly class TicketDraftRequest
{
    public const int MAX_TITLE_LENGTH = 500;
    public const int MAX_TEXT_LENGTH = 200_000;

    public function __construct(
        #[Assert\Length(max: self::MAX_TITLE_LENGTH)]
        public string $title = '',
        #[Assert\Length(max: self::MAX_TEXT_LENGTH)]
        public string $rawText = '',
        #[Assert\Positive]
        public ?int $parentId = null,
    ) {
    }
}
