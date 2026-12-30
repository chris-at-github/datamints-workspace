<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\TicketMessage;
use App\Service\Ticket\Markdown\OdooMarkdownReader;

/**
 * Writes the messages of a ticket for the AI.
 */
final readonly class ConversationWriter
{
    public const int MAX_LENGTH = 50_000;

    public function __construct(
        private OdooMarkdownReader $markdownReader,
    ) {
    }

    /**
     * @param list<TicketMessage> $messages the latest first, the oldest are left out if the text gets too long
     */
    public function write(array $messages): string
    {
        return mb_substr($this->writeUntilTooLong($messages), 0, self::MAX_LENGTH);
    }

    /**
     * @param list<TicketMessage> $messages the latest first
     */
    public function isTooLong(array $messages): bool
    {
        return mb_strlen($this->writeUntilTooLong($messages)) > self::MAX_LENGTH;
    }

    /**
     * @param list<TicketMessage> $messages
     */
    private function writeUntilTooLong(array $messages): string
    {
        $conversation = '';

        foreach ($messages as $message) {
            $text = $this->markdownReader->toMarkdown($message->html);

            if ('' === $text) {
                continue;
            }

            $conversation .= \sprintf(
                "### %s, %s, %s\n\n%s\n\n",
                $message->internal ? 'Interne Notiz, für den Kunden nicht sichtbar' : 'Nachricht',
                '' === $message->author ? 'unbekannt' : $message->author,
                $message->date->format('d.m.Y H:i'),
                $text,
            );

            if (mb_strlen($conversation) > self::MAX_LENGTH) {
                break;
            }
        }

        return $conversation;
    }
}
