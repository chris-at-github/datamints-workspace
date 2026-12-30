<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\PreparedTexts;
use App\Dto\Ticket\SuggestionRequest;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\Ai\AiException;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiUsageLog;

/**
 * Lets the AI revise the texts of an existing ticket. Its answer only goes back to the editor, nothing is stored.
 */
final readonly class TicketTextAssistant
{
    public function __construct(
        private AiClient $aiClient,
        private AiUsageLog $usageLog,
        private TicketEditPrompt $prompt,
        private TicketEditor $editor,
        private TicketViewer $viewer,
    ) {
    }

    /**
     * @throws ApiProblemException if the ticket cannot be changed or read
     * @throws OdooException
     * @throws AiException
     */
    public function suggest(User $user, TicketType $type, int $odooId, SuggestionRequest $request): PreparedTexts
    {
        $this->editor->getEditableEntry($user, $type, $odooId);
        $input = $this->prompt->createInput(
            $request,
            TicketType::Project === $type ? $this->viewer->getDetails($user, $type, $odooId)->parent?->title : null,
            $request->includeConversation ? $this->viewer->getConversation($user, $type, $odooId)->messages : null,
        );

        $startedAt = hrtime(true);
        $answer = $this->aiClient->ask($this->prompt->getInstructions(), $input, TicketTextFormat::SCHEMA);
        $this->usageLog->record($user, $type->value.' '.$odooId, $answer, (hrtime(true) - $startedAt) / 1e9);

        return TicketTextFormat::read($answer->data);
    }
}
