<?php

declare(strict_types=1);

namespace App\Service\Ticket\Message;

use App\Dto\Ticket\MessageSuggestionRequest;
use App\Dto\Ticket\SuggestedMessage;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\Ai\AiException;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiUsageLog;
use App\Service\Odoo\OdooAccount;
use App\Service\Ticket\OdooTicketReader;
use App\Service\Ticket\Stage\OdooStageReader;
use App\Service\Ticket\TicketEditor;
use App\Service\Ticket\TicketViewer;

/**
 * Lets the AI word a message to the customer. Its answer only goes back to the browser, nothing is stored or sent.
 */
final readonly class CustomerMessageAssistant
{
    public function __construct(
        private AiClient $aiClient,
        private AiUsageLog $usageLog,
        private CustomerMessagePrompt $prompt,
        private OdooAccount $odooAccount,
        private OdooTicketReader $ticketReader,
        private OdooStageReader $stageReader,
        private TicketEditor $editor,
        private TicketViewer $viewer,
    ) {
    }

    /**
     * @throws ApiProblemException if the ticket cannot be changed or read
     * @throws OdooException
     * @throws AiException
     */
    public function suggest(User $user, TicketType $type, int $odooId, MessageSuggestionRequest $request): SuggestedMessage
    {
        $this->editor->getEditableEntry($user, $type, $odooId);
        $client = $this->odooAccount->createClient($user);
        $stage = $this->stageReader->read($client, $type, $odooId);
        $input = $this->prompt->createInput(
            $request,
            $user->getName(),
            $this->ticketReader->getTexts($client, $type, $odooId),
            $this->viewer->getConversation($user, $type, $odooId)->messages,
            $stage,
        );

        $startedAt = hrtime(true);
        $answer = $this->aiClient->ask($this->prompt->getInstructions(), $input, CustomerMessagePrompt::SCHEMA);
        $this->usageLog->record($user, $type->value.' '.$odooId, $answer, (hrtime(true) - $startedAt) / 1e9);

        return $this->prompt->readAnswer($answer->data, $stage);
    }
}
