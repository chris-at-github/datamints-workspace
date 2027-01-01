<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\TicketMessage;
use App\Entity\CustomerMessage;
use App\Entity\Ticket;
use App\Entity\User;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\CustomerMessageRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Ticket\Markdown\TicketMarkdownWriter;
use App\Service\Ticket\Stage\OdooStageReader;
use App\Service\Ticket\Stage\StageChoice;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads a ticket from Odoo for Claude. The caller checks the release.
 */
final readonly class TicketMarkdown
{
    public function __construct(
        private TicketViewer $viewer,
        private TicketEditor $editor,
        private TicketMarkdownWriter $writer,
        private OdooAccount $odooAccount,
        private OdooStageReader $stageReader,
        private StageChoice $stageChoice,
        private CustomerMessageRepository $messageRepository,
    ) {
    }

    /**
     * @throws ApiProblemException if the user may not read the ticket anymore
     * @throws OdooException
     */
    public function getTicket(User $user, Ticket $ticket): string
    {
        $type = $ticket->getType();
        $odooId = $ticket->getOdooId();

        return $this->writer->writeTicket(
            $this->viewer->getDetails($user, $type, $odooId),
            $this->editor->getTexts($user, $type, $odooId),
            $this->editor->getRevisions($user, $type, $odooId),
            $this->viewer->getConversation($user, $type, $odooId),
            $this->stageChoice->select($this->stageReader->read($this->odooAccount->createClient($user), $type, $odooId), null),
            $this->messageRepository->findUnposted($user, $ticket) instanceof CustomerMessage,
        );
    }

    /**
     * @param int $before id of a message, the older ones are returned
     *
     * @throws ApiProblemException if the ticket has no such message
     * @throws OdooException
     */
    public function getOlderMessages(User $user, Ticket $ticket, int $before): string
    {
        $messages = $this->viewer->getConversation($user, $ticket->getType(), $ticket->getOdooId())->messages;
        $index = array_find_key($messages, static fn (TicketMessage $message): bool => $message->id === $before)
            ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'message_not_found', \sprintf('The ticket has no message %d.', $before));

        return $this->writer->writeMessages(\array_slice($messages, $index + 1));
    }
}
