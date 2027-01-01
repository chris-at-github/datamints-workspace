<?php

declare(strict_types=1);

namespace App\Service\Ticket\Stage;

use App\Dto\Odoo\OdooTicketStage;
use App\Enum\KnownStage;

/**
 * Lets the AI propose a stage together with a text.
 */
final readonly class StagePrompt
{
    private const string UNCHANGED = 'unchanged';

    public const array SCHEMA = ['type' => 'string', 'enum' => [self::UNCHANGED, KnownStage::InProgress->value, KnownStage::Acceptance->value, KnownStage::Waiting->value, KnownStage::Done->value]];

    public function __construct(
        private StageChoice $choice,
    ) {
    }

    /**
     * @param OdooTicketStage|null $ticket null if the stage cannot change with the text
     *
     * @return array<string, string> texts by their name
     */
    public function createInput(?OdooTicketStage $ticket): array
    {
        $proposable = $ticket instanceof OdooTicketStage ? $this->choice->findProposable($ticket) : [];

        return [
            'phase' => $ticket->current->name ?? '',
            'moegliche_phasen' => implode("\n", array_map(static fn (KnownStage $stage): string => \sprintf('- `%s`: %s', $stage->value, $stage->getOdooName()), $proposable)),
        ];
    }

    /**
     * @param array<array-key, mixed> $answer
     *
     * @return KnownStage|null null if the AI proposes nothing, or something the ticket cannot do
     */
    public function readAnswer(array $answer, OdooTicketStage $ticket): ?KnownStage
    {
        $stage = \is_string($answer['stage'] ?? null) ? KnownStage::tryFrom($answer['stage']) : null;

        return \in_array($stage, $this->choice->findProposable($ticket), true) ? $stage : null;
    }
}
