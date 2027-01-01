<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\NewDraft;
use App\Dto\Ticket\NewMessage;
use App\Dto\Ticket\Notifications;
use App\Entity\User;
use App\Repository\CustomerMessageRepository;
use App\Repository\TicketDraftRepository;
use Psr\Clock\ClockInterface;

/**
 * Reads what the assistant of the user did or asks for. Every open page asks for it, so it never calls Odoo.
 */
final readonly class NotificationReader
{
    private const string AGE = '-24 hours';

    public function __construct(
        private ReleaseRequests $requests,
        private TicketDraftRepository $draftRepository,
        private CustomerMessageRepository $messageRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Also has drafts that are in the archive or a ticket by now, and messages that are sent: one that comes back would look new to the page.
     */
    public function read(User $user): Notifications
    {
        $since = $this->clock->now()->modify(self::AGE);

        return new Notifications(
            $this->requests->findOpen($user),
            array_map(NewDraft::fromDraft(...), $this->draftRepository->findCreatedByAssistant($user, $since)),
            array_map(NewMessage::fromMessage(...), $this->messageRepository->findCreatedByAssistant($user, $since)),
        );
    }
}
