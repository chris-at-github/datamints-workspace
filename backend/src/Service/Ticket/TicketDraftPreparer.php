<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\PreparedTexts;
use App\Dto\Ticket\TicketDraftDetails;
use App\Dto\Ticket\TicketDraftTexts;
use App\Entity\TicketDraft;
use App\Entity\User;
use App\Enum\TicketDraftState;
use App\Exception\Ai\AiException;
use App\Exception\ApiProblemException;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiUsageLog;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the AI structure and refine the texts of a draft.
 */
final readonly class TicketDraftPreparer
{
    public function __construct(
        private AiClient $aiClient,
        private TicketDraftPrompt $prompt,
        private TicketDrafts $drafts,
        private ClockInterface $clock,
        private AiUsageLog $usageLog,
    ) {
    }

    /**
     * Prepares the draft by the rules, or refines it with an instruction.
     *
     * The draft is not locked meanwhile. If its texts have changed when the answer arrives, the answer is discarded.
     *
     * @throws ApiProblemException if the draft is locked, empty or was changed since it was read
     * @throws AiException
     */
    public function prepare(User $user, int $id, int $version, string $instruction): TicketDraftDetails
    {
        $draft = $this->drafts->get($user, $id);
        $instruction = trim($instruction);
        $texts = $draft->getTexts();

        // Checked again with the answer, but a call that is of no use costs money.
        if (TicketDraftState::Open !== $draft->getState($this->clock->now())) {
            throw $this->drafts->createLockedException();
        }

        if ($version !== $draft->getVersion()) {
            throw $this->drafts->createOutdatedException();
        }

        if ('' === $instruction && '' === trim($draft->getRawText()) && '' === trim($texts->description)) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'nothing_to_prepare', 'The draft has no text to prepare.');
        }

        $prepared = $this->ask($user, $draft, $instruction);

        // A title of the user stays, unless the instruction could be about it.
        if ('' === $instruction && '' !== trim($texts->title)) {
            $prepared = new PreparedTexts(
                new TicketDraftTexts($texts->title, $prepared->texts->description, $prepared->texts->internalDescription),
                $prepared->feedback,
            );
        }

        $isStored = $this->drafts->whileOpen($draft, function (TicketDraft $draft) use ($texts, $prepared): bool {
            if (!$draft->getTexts()->equals($texts)) {
                return false;
            }

            $draft->prepare($prepared, $this->clock->now());

            return true;
        });

        if (!$isStored) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, 'draft_changed', 'The draft was changed while the AI was working, its answer was discarded.');
        }

        return $this->drafts->getDetails($user, $id);
    }

    /**
     * Restores the draft from before the last change of the AI or Claude.
     *
     * @param bool $discardChanges whether changes made by hand since then may be lost
     *
     * @throws ApiProblemException if the draft is locked or was changed since it was read, or there is nothing to undo or a change to lose
     */
    public function undo(User $user, int $id, int $version, bool $discardChanges): TicketDraftDetails
    {
        $problem = $this->drafts->whileOpen($this->drafts->get($user, $id), function (TicketDraft $draft) use ($version, $discardChanges): ?ApiProblemException {
            if ($version !== $draft->getVersion()) {
                return $this->drafts->createOutdatedException();
            }

            if ($draft->isChangedSinceAi() && !$discardChanges) {
                return new ApiProblemException(Response::HTTP_CONFLICT, 'changed_since_ai', 'The draft was changed by hand since then.');
            }

            return $draft->undoPreparation($this->clock->now())
                ? null
                : new ApiProblemException(Response::HTTP_CONFLICT, 'nothing_to_undo', 'There is no change to undo.');
        });

        return $problem instanceof ApiProblemException ? throw $problem : $this->drafts->getDetails($user, $id);
    }

    private function ask(User $user, TicketDraft $draft, string $instruction): PreparedTexts
    {
        $startedAt = hrtime(true);
        $answer = $this->aiClient->ask($this->prompt->getInstructions(), $this->prompt->createInput($draft, $instruction), TicketTextFormat::SCHEMA);
        $this->usageLog->record($user, 'draft '.$draft->getId(), $answer, (hrtime(true) - $startedAt) / 1e9);

        return $this->prompt->readAnswer($answer->data);
    }
}
