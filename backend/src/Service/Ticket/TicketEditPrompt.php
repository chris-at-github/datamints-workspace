<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\SuggestionRequest;
use App\Dto\Ticket\TicketMessage;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What the AI gets to revise the texts of an existing ticket.
 */
final readonly class TicketEditPrompt
{
    public const int MAX_CONVERSATION_LENGTH = 50_000;

    public function __construct(
        #[Autowire('%kernel.project_dir%/prompts/ticket-edit.md')]
        private string $path,
        private OdooMarkdownReader $markdownReader,
    ) {
    }

    /**
     * Read every time, so changed rules apply at once.
     */
    public function getInstructions(): string
    {
        $instructions = file_get_contents($this->path);

        return false === $instructions ? throw new \RuntimeException('The prompt file cannot be read.') : $instructions;
    }

    /**
     * @param string|null              $parentTitle only for a subtask
     * @param list<TicketMessage>|null $messages    the latest first, null if the user did not include them
     */
    public function createInput(SuggestionRequest $request, ?string $parentTitle, ?array $messages): string
    {
        return TicketTextFormat::write([
            ...(null === $parentTitle ? [] : ['hauptaufgabe' => $parentTitle]),
            ...(null === $messages ? [] : ['konversation' => $this->writeConversation($messages)]),
            'titel' => $request->title,
            'beschreibung' => $request->description,
            'interne_beschreibung' => $request->internalDescription,
            'anweisung' => $request->instruction,
        ]);
    }

    /**
     * @param list<TicketMessage> $messages
     */
    private function writeConversation(array $messages): string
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

            if (mb_strlen($conversation) > self::MAX_CONVERSATION_LENGTH) {
                return mb_substr($conversation, 0, self::MAX_CONVERSATION_LENGTH);
            }
        }

        return $conversation;
    }
}
