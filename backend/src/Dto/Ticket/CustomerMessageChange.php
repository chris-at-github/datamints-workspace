<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\KnownStage;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CustomerMessageChange
{
    private const int MAX_ATTACHMENTS = 100;

    /**
     * @param list<int> $attachmentIds
     */
    public function __construct(
        // The version the change is based on.
        public int $version,
        // Markdown.
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: TicketDraftRequest::MAX_TEXT_LENGTH)]
        public string $text,
        // Attachments of the ticket that go out with the message.
        #[Assert\Count(max: self::MAX_ATTACHMENTS)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $attachmentIds,
        // The latest proposal of the AI, null if it has none.
        public ?KnownStage $proposedStage = null,
    ) {
    }
}
