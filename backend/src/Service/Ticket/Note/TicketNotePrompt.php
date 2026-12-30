<?php

declare(strict_types=1);

namespace App\Service\Ticket\Note;

use App\Dto\Odoo\OdooTicketTexts;
use App\Dto\Ticket\NoteSuggestionRequest;
use App\Dto\Ticket\SuggestedNote;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketMessage;
use App\Enum\TicketField;
use App\Exception\Ai\AiAnswerException;
use App\Service\Ticket\ConversationWriter;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use App\Service\Ticket\PromptReader;
use App\Service\Ticket\TicketTextFormat;

/**
 * What the AI gets to word a note, and how its answer is read.
 */
final readonly class TicketNotePrompt
{
    public const array SCHEMA = [
        'type' => 'object',
        'properties' => ['note' => ['type' => 'string'], 'contradiction' => ['type' => 'string'], 'feedback' => ['type' => 'string']],
        'required' => ['note', 'contradiction', 'feedback'],
        'additionalProperties' => false,
    ];

    // Descriptions are only context here.
    public const int MAX_DESCRIPTION_LENGTH = 50_000;

    public function __construct(
        private PromptReader $promptReader,
        private OdooMarkdownReader $markdownReader,
        private ConversationWriter $conversationWriter,
    ) {
    }

    public function getInstructions(): string
    {
        return $this->promptReader->read('ticket-note');
    }

    /**
     * @param list<TicketMessage> $messages the latest first
     */
    public function createInput(NoteSuggestionRequest $request, OdooTicketTexts $ticket, array $messages): string
    {
        return TicketTextFormat::write([
            'titel' => $ticket->get(TicketField::Title),
            'beschreibung' => $this->readDescription($ticket, TicketField::Description),
            'interne_beschreibung' => $this->readDescription($ticket, TicketField::InternalDescription),
            'konversation' => $this->conversationWriter->write($messages),
            'dateien' => implode("\n", array_map(static fn (string $name): string => '- '.$name, $request->files)),
            'notiz' => $request->text,
            'anweisung' => $request->instruction,
        ]);
    }

    /**
     * @param array<array-key, mixed> $answer
     *
     * @throws AiAnswerException if there is no note, or it could not be saved
     */
    public function readAnswer(array $answer): SuggestedNote
    {
        $text = TicketTextFormat::readText($answer, 'note', TicketDraftRequest::MAX_TEXT_LENGTH);

        return '' === $text ? throw new AiAnswerException('The AI returned no note.') : new SuggestedNote($text, TicketTextFormat::readText($answer, 'contradiction', TicketDraftRequest::MAX_TEXT_LENGTH), TicketTextFormat::readText($answer, 'feedback', TicketDraftRequest::MAX_TEXT_LENGTH));
    }

    private function readDescription(OdooTicketTexts $ticket, TicketField $field): string
    {
        return mb_substr($this->markdownReader->toMarkdown($ticket->get($field)), 0, self::MAX_DESCRIPTION_LENGTH);
    }
}
