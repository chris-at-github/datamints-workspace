<?php

declare(strict_types=1);

namespace App\Service\Ticket\Note;

use App\Dto\Ticket\ChosenStage;
use App\Entity\OutgoingMessage;
use App\Entity\User;
use App\Enum\OutgoingState;
use App\Enum\StageProblem;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\Outgoing\OutgoingMessagePoster;
use App\Service\Ticket\TicketEditor;
use Psr\Clock\ClockInterface;

/**
 * Posts a note with its files in Odoo, at most once. After a lost answer posting it again asks Odoo first.
 */
final readonly class TicketNotePoster
{
    public function __construct(
        private OdooConfiguration $configuration,
        private OdooAccount $odooAccount,
        private OutgoingMessagePoster $poster,
        private TicketEditor $editor,
        private TicketNotes $notes,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Does nothing if the note is in Odoo already, e.g. because the browser lost the answer.
     *
     * @return StageProblem|null why the stage did not change, null if it did or was not meant to
     *
     * @throws ApiProblemException if the note was not posted, or it is not known whether it was
     * @throws OdooException
     */
    public function post(User $user, int $id, ?ChosenStage $stage = null): ?StageProblem
    {
        $this->configuration->requireWriting();
        $note = $this->notes->get($user, $id);
        $ticket = $note->getTicket();

        if (OutgoingState::Posted === $note->getState($this->clock->now())) {
            return null;
        }

        $this->editor->getEditableEntry($user, $ticket->getType(), $ticket->getOdooId());
        $client = $this->odooAccount->createClient($user);
        $isUnclear = OutgoingState::Unclear === $note->getState($this->clock->now());

        if (!$this->poster->recover($client, $note)) {
            $this->poster->send($client, $note, static function (OutgoingMessage $note) use ($stage, $isUnclear): null {
                // After a lost answer the choice of the first attempt still counts. After a refusal the user has decided again.
                if ($stage instanceof ChosenStage || !$isUnclear) {
                    $note->chooseStage($stage?->id, $stage?->seen);
                }

                return null;
            });
        }

        return $this->poster->changeStage($client, $note);
    }
}
