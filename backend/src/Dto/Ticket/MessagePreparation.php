<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Enum\KnownStage;

/**
 * What the assistant needs for a message to the customer.
 */
final readonly class MessagePreparation
{
    /**
     * @param list<string>     $recipients     only names
     * @param list<KnownStage> $possibleStages
     */
    public function __construct(
        // Null if the ticket has no message that is not sent.
        public ?CustomerMessageDetails $message,
        public string $sender,
        public array $recipients,
        // Empty if the ticket has none.
        public string $stage,
        public array $possibleStages,
    ) {
    }
}
