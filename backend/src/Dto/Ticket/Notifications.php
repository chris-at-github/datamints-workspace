<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * What an open page tells the user. It compares the ids to find out what is new.
 */
final readonly class Notifications
{
    /**
     * @param list<ReleaseRequestDetails> $requests
     * @param list<NewDraft>              $drafts
     * @param list<NewMessage>            $messages to customers
     */
    public function __construct(
        public array $requests,
        public array $drafts,
        public array $messages,
    ) {
    }
}
