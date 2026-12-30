<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\SuggestedTexts;
use App\Dto\Ticket\SuggestionRequest;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketMessage;
use App\Dto\Ticket\TicketTexts;
use App\Enum\TicketField;
use App\Exception\Ai\AiAnswerException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What the AI gets to work a text into a description of an existing ticket, and how its answer is read.
 */
final readonly class TicketEditPrompt
{
    public const array SCHEMA = [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string'],
            'text' => ['type' => 'string'],
            'contradiction' => ['type' => 'string'],
            'feedback' => ['type' => 'string'],
        ],
        'required' => ['title', 'text', 'contradiction', 'feedback'],
        'additionalProperties' => false,
    ];

    private const string TOO_LONG = '(zu lang, nicht enthalten)';

    public function __construct(
        #[Autowire('%kernel.project_dir%/prompts/ticket-edit.md')]
        private string $path,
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
     * @param string|null         $parentTitle only for a subtask
     * @param list<TicketMessage> $messages    the latest first
     */
    public function createInput(SuggestionRequest $request, TicketTexts $ticket, ?string $parentTitle, array $messages): string
    {
        return TicketTextFormat::write([
            ...(null === $parentTitle ? [] : ['hauptaufgabe' => $parentTitle]),
            'konversation' => $this->conversationWriter->write($messages),
            'titel' => $ticket->title->text ?? self::TOO_LONG,
            'beschreibung' => $ticket->description->text ?? self::TOO_LONG,
            'interne_beschreibung' => $ticket->internalDescription->text ?? self::TOO_LONG,
            'ziel' => TicketField::Description === $request->field ? 'beschreibung' : 'interne_beschreibung',
            'neuer_text' => $request->text,
            'anweisung' => $request->instruction,
        ]);
    }

    /**
     * @param array<array-key, mixed> $answer
     *
     * @throws AiAnswerException if a text is missing, or the ticket could not be saved with it
     */
    public function readAnswer(array $answer, SuggestionRequest $request, TicketTexts $ticket): SuggestedTexts
    {
        $title = TicketTextFormat::readText($answer, 'title', TicketDraftRequest::MAX_TITLE_LENGTH);
        $text = TicketTextFormat::readText($answer, 'text', TicketDraftRequest::MAX_TEXT_LENGTH);

        // A text that is only added never empties a description.
        if ('' === $text && !$request->hasInstruction()) {
            throw new AiAnswerException('The AI returned no text.');
        }

        // The rules forbid it as well, but the title is not worth the trust.
        $mayRename = $request->hasInstruction() && '' !== $title && null !== $ticket->title->text;

        return new SuggestedTexts(
            $mayRename ? $title : (string) $ticket->title->text,
            $text,
            $ticket,
            TicketTextFormat::readText($answer, 'contradiction', TicketDraftRequest::MAX_TEXT_LENGTH),
            TicketTextFormat::readText($answer, 'feedback', TicketDraftRequest::MAX_TEXT_LENGTH),
        );
    }
}
