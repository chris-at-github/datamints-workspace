<?php

declare(strict_types=1);

namespace App\Service\Ticket\Stage;

use App\Dto\Odoo\OdooStage;
use App\Dto\Odoo\OdooTicketStage;
use App\Enum\KnownStage;
use App\Enum\StageProblem;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooClient;
use Psr\Log\LoggerInterface;

/**
 * Moves a ticket to another stage after a message or note was sent. An error must not look like the message failed, so
 * it is returned instead of thrown.
 */
final readonly class StageChanger
{
    public function __construct(
        private OdooStageReader $stageReader,
        private StageChoice $choice,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param int|null $seenId the stage of the ticket when the user chose the new one
     *
     * @return StageProblem|null null if the ticket is in the stage
     */
    public function change(OdooClient $client, TicketType $type, int $odooId, int $targetId, ?int $seenId): ?StageProblem
    {
        try {
            $ticket = $this->stageReader->read($client, $type, $odooId);

            if ($ticket->current?->id === $targetId) {
                return null;
            }

            if ($ticket->current?->id !== $seenId) {
                return StageProblem::ChangedMeanwhile;
            }

            $target = array_find($this->choice->findOptions($ticket), static fn (OdooStage $stage): bool => $stage->id === $targetId);

            if (!$target instanceof OdooStage) {
                return StageProblem::Unavailable;
            }

            $this->write($client, $type, $odooId, $ticket, $target);

            return null;
        } catch (OdooException|ApiProblemException $exception) {
            $this->logger->warning('The stage of a ticket could not be changed.', ['exception' => $exception]);

            return StageProblem::Failed;
        }
    }

    /**
     * @throws ApiProblemException
     * @throws OdooException
     */
    private function write(OdooClient $client, TicketType $type, int $odooId, OdooTicketStage $ticket, OdooStage $target): void
    {
        $known = array_find(KnownStage::cases(), $target->is(...));
        $completion = max($ticket->completion, $known?->getMinCompletion() ?? 0);
        $values = ['stage_id' => $target->id];

        if ($completion !== $ticket->completion) {
            $values['completion_percentage'] = $completion;
        }

        try {
            $client->call($type->getModel(), 'write', ['ids' => [$odooId], 'vals' => $values]);
        } catch (OdooException $exception) {
            // The answer may be lost although Odoo has changed the stage.
            if ($this->stageReader->read($client, $type, $odooId)->current?->id !== $target->id) {
                throw $exception;
            }
        }
    }
}
