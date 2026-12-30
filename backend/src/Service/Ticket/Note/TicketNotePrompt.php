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
use App\Service\Ticket\TicketTextFormat;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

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
        #[Autowire('%kernel.project_dir%/prompts/ticket-note.md')]
        private string $path,
        private OdooMarkdownReader $markdownReader,
        private ConversationWriter $conversationWriter,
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
