<?php

declare(strict_types=1);

namespace App\Service\Ticket\Note;

use App\Dto\Odoo\OdooTicketStage;
use App\Dto\Ticket\NoteSuggestionRequest;
use App\Dto\Ticket\StageSelection;
use App\Dto\Ticket\SuggestedNote;
use App\Dto\Ticket\TicketMessage;
use App\Entity\User;
use App\Enum\KnownStage;
use App\Enum\TicketType;
use App\Exception\Ai\AiException;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiUsageLog;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooClient;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\OdooTicketReader;
use App\Service\Ticket\Stage\OdooStageReader;
use App\Service\Ticket\Stage\OpenSubtasks;
use App\Service\Ticket\Stage\StageChoice;
use App\Service\Ticket\Stage\StagePrompt;
use App\Service\Ticket\TicketEditor;
use App\Service\Ticket\TicketViewer;

/**
 * Lets the AI word a note from keywords. Its answer only goes back to the browser, nothing is stored.
 */
final readonly class TicketNoteAssistant
{
    public function __construct(
        private OdooConfiguration $configuration,
        private AiClient $aiClient,
        private AiUsageLog $usageLog,
        private TicketNotePrompt $prompt,
        private OdooAccount $odooAccount,
        private OdooTicketReader $ticketReader,
        private TicketEditor $editor,
        private TicketViewer $viewer,
        private OdooStageReader $stageReader,
        private StagePrompt $stagePrompt,
        private StageChoice $stageChoice,
        private OpenSubtasks $openSubtasks,
    ) {
    }

    /**
     * @throws ApiProblemException if the ticket cannot be changed or read
     * @throws OdooException
     * @throws AiException
     */
    public function suggest(User $user, TicketType $type, int $odooId, NoteSuggestionRequest $request): SuggestedNote
    {
        $this->configuration->requireWriting();
        $this->editor->getEditableEntry($user, $type, $odooId);
        $client = $this->odooAccount->createClient($user);
        // Changing a posted note says nothing new about the ticket.
        $stage = null === $request->message ? $this->stageReader->read($client, $type, $odooId) : null;
        $input = $this->prompt->createInput(
            $request,
            $this->ticketReader->getTexts($client, $type, $odooId),
            array_values(array_filter(
                $this->viewer->getConversation($user, $type, $odooId)->messages,
                static fn (TicketMessage $message): bool => $message->id !== $request->message,
            )),
            $stage,
        );

        $startedAt = hrtime(true);
        $answer = $this->aiClient->ask($this->prompt->getInstructions(), $input, TicketNotePrompt::SCHEMA);
        $this->usageLog->record($user, $type->value.' '.$odooId, $answer, (hrtime(true) - $startedAt) / 1e9);

        return $this->prompt->readAnswer($answer->data, $stage instanceof OdooTicketStage ? $this->select($client, $type, $odooId, $answer->data, $stage) : null);
    }

    /**
     * @param array<array-key, mixed> $answer
     */
    private function select(OdooClient $client, TicketType $type, int $odooId, array $answer, OdooTicketStage $stage): ?StageSelection
    {
        $proposal = $this->stagePrompt->readAnswer($answer, $stage);

        return $proposal instanceof KnownStage ? $this->stageChoice->select($stage, $proposal, $this->openSubtasks->count($client, $type, $odooId, $stage)) : null;
    }
}
