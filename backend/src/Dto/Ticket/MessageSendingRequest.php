<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * The confirmation of the user.
 */
final readonly class MessageSendingRequest
{
    public function __construct(
        // Of the MessageSending the user has seen.
        public string $state,
        // Id of the stage after sending, null to keep it.
        public ?int $stage,
    ) {
    }
}
