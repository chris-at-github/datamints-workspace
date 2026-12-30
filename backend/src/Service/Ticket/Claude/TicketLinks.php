<?php

declare(strict_types=1);

namespace App\Service\Ticket\Claude;

use App\Dto\Ticket\TicketMessage;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\TicketField;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use App\Service\Ticket\Markdown\TicketLinkRestorer;
use App\Service\Ticket\TicketEditor;
use App\Service\Ticket\TicketViewer;

/**
 * Restores the links in a text of Claude, with images and files from everything Claude can read in the ticket.
 */
final readonly class TicketLinks
{
    public function __construct(
        private TicketLinkRestorer $restorer,
        private TicketEditor $editor,
        private TicketViewer $viewer,
        private OdooMarkdownReader $markdownReader,
    ) {
    }

    /**
     * @param string $source the text it replaces, as Markdown with its tokens
     *
     * @throws ApiProblemException if a link would stay without the token it needs
     * @throws OdooException
     */
    public function restore(User $user, Ticket $ticket, string $text, string $source = ''): string
    {
        // Most texts do not need the calls.
        return $this->restorer->restore($text, $source, $this->restorer->hasNewFile($text, $source) ? $this->readTexts($user, $ticket) : []);
    }

    /**
     * @return list<string>
     */
    private function readTexts(User $user, Ticket $ticket): array
    {
        $texts = $this->editor->getTexts($user, $ticket->getType(), $ticket->getOdooId());
        $messages = $this->viewer->getConversation($user, $ticket->getType(), $ticket->getOdooId())->messages;

        return [
            (string) $texts->get(TicketField::Description)->text,
            (string) $texts->get(TicketField::InternalDescription)->text,
            ...array_map(fn (TicketMessage $message): string => $this->markdownReader->toMarkdown($message->html), $messages),
        ];
    }
}
