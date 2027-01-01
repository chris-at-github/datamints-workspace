<?php

declare(strict_types=1);

namespace App\Service\Ticket\Message;

use App\Dto\Odoo\OdooTicketStage;
use App\Dto\Odoo\OdooTicketTexts;
use App\Dto\Ticket\MessageSuggestionRequest;
use App\Dto\Ticket\SuggestedMessage;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketMessage;
use App\Enum\TicketField;
use App\Exception\Ai\AiAnswerException;
use App\Service\Ticket\ConversationWriter;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use App\Service\Ticket\PromptReader;
use App\Service\Ticket\Stage\StagePrompt;
use App\Service\Ticket\TicketTextFormat;

/**
 * What the AI gets to word a message to the customer, and how its answer is read.
 */
final readonly class CustomerMessagePrompt
{
    public const array SCHEMA = [
        'type' => 'object',
        'properties' => ['message' => ['type' => 'string'], 'contradiction' => ['type' => 'string'], 'feedback' => ['type' => 'string'], 'stage' => StagePrompt::SCHEMA],
        'required' => ['message', 'contradiction', 'feedback', 'stage'],
        'additionalProperties' => false,
    ];

    // Descriptions are only context here.
    private const int MAX_DESCRIPTION_LENGTH = 50_000;

    public function __construct(
        private PromptReader $promptReader,
        private OdooMarkdownReader $markdownReader,
        private ConversationWriter $conversationWriter,
        private StagePrompt $stagePrompt,
    ) {
    }

    public function getInstructions(): string
    {
        return $this->promptReader->read('ticket-message');
    }

    /**
     * @param string              $sender   name of the user
     * @param list<TicketMessage> $messages the latest first
     */
    public function createInput(MessageSuggestionRequest $request, string $sender, OdooTicketTexts $ticket, array $messages, OdooTicketStage $stage): string
    {
        return TicketTextFormat::write([
            'titel' => $ticket->get(TicketField::Title),
            'beschreibung' => $this->readDescription($ticket, TicketField::Description),
            'interne_beschreibung' => $this->readDescription($ticket, TicketField::InternalDescription),
            'konversation' => $this->conversationWriter->write($messages),
            'absender' => $sender,
            'dateien' => implode("\n", array_map(static fn (string $name): string => '- '.$name, $request->files)),
            ...$this->stagePrompt->createInput($stage),
            'nachricht' => $request->text,
            'anweisung' => $request->instruction,
        ]);
    }

    /**
     * @param array<array-key, mixed> $answer
     *
     * @throws AiAnswerException if there is no message, or it could not be saved
     */
    public function readAnswer(array $answer, OdooTicketStage $stage): SuggestedMessage
    {
        $text = TicketTextFormat::readText($answer, 'message', TicketDraftRequest::MAX_TEXT_LENGTH);

        return '' === $text ? throw new AiAnswerException('The AI returned no message.') : new SuggestedMessage($text, TicketTextFormat::readText($answer, 'contradiction', TicketDraftRequest::MAX_TEXT_LENGTH), TicketTextFormat::readText($answer, 'feedback', TicketDraftRequest::MAX_TEXT_LENGTH), $this->stagePrompt->readAnswer($answer, $stage));
    }

    private function readDescription(OdooTicketTexts $ticket, TicketField $field): string
    {
        return mb_substr($this->markdownReader->toMarkdown($ticket->get($field)), 0, self::MAX_DESCRIPTION_LENGTH);
    }
}
