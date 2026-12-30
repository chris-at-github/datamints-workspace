<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\SuggestedTexts;
use App\Dto\Ticket\SuggestionRequest;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\Ai\AiException;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiUsageLog;
use App\Service\Odoo\OdooConfiguration;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the AI work a text into a description. Its answer only goes back to the browser, nothing is stored.
 */
final readonly class TicketTextAssistant
{
    public function __construct(
        private OdooConfiguration $configuration,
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
    public function suggest(User $user, TicketType $type, int $odooId, SuggestionRequest $request): SuggestedTexts
    {
        $this->configuration->requireWriting();
        $this->editor->getEditableEntry($user, $type, $odooId);
        $ticket = $this->editor->getTexts($user, $type, $odooId);

        if (null === $ticket->get($request->field)->text) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'text_too_long', 'The description is too long to be changed here.');
        }

        $input = $this->prompt->createInput(
            $request,
            $ticket,
            TicketType::Project === $type ? $this->viewer->getDetails($user, $type, $odooId)->parent?->title : null,
            $this->viewer->getConversation($user, $type, $odooId)->messages,
        );

        $startedAt = hrtime(true);
        $answer = $this->aiClient->ask($this->prompt->getInstructions(), $input, TicketEditPrompt::SCHEMA);
        $this->usageLog->record($user, $type->value.' '.$odooId, $answer, (hrtime(true) - $startedAt) / 1e9);

        return $this->prompt->readAnswer($answer->data, $request, $ticket);
    }
}
