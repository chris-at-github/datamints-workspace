<?php

declare(strict_types=1);

namespace App\Service\Ticket\Stage;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Odoo\OdooStage;
use App\Dto\Odoo\OdooTicketStage;
use App\Enum\TicketType;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooClient;
use Psr\Log\LoggerInterface;

/**
 * Counts the subtasks that are still open when a task could be closed. This is only a hint, so an error is no reason to
 * stop.
 */
final readonly class OpenSubtasks
{
    public function __construct(
        private StageChoice $choice,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return int|null null if Odoo did not tell
     */
    public function count(OdooClient $client, TicketType $type, int $odooId, OdooTicketStage $ticket): ?int
    {
        if (TicketType::Project !== $type || !$this->choice->findClosing($ticket) instanceof OdooStage) {
            return 0;
        }

        try {
            $stageIds = array_map(
                static fn (OdooRecord $subtask): ?int => $subtask->getReference('stage_id')?->id,
                OdooRecord::fromAnswer($client->call($type->getModel(), 'search_read', ['domain' => [['parent_id', '=', $odooId]], 'fields' => ['stage_id']])),
            );
            $closedIds = $this->findClosed($client, array_values(array_unique(array_filter($stageIds, is_int(...)))));
        } catch (OdooException $exception) {
            $this->logger->warning('The open subtasks of a task could not be read.', ['exception' => $exception]);

            return null;
        }

        return \count(array_filter($stageIds, static fn (?int $id): bool => !\in_array($id, $closedIds, true)));
    }

    /**
     * By id, because a subtask can belong to another project with other stages.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     *
     * @throws OdooException
     */
    private function findClosed(OdooClient $client, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $stages = array_map(
            static fn (OdooRecord $stage): OdooStage => new OdooStage($stage->getId(), $stage->getString('name'), $stage->getBool('fold')),
            OdooRecord::fromAnswer($client->call('project.task.type', 'search_read', ['domain' => [['id', 'in', $ids]], 'fields' => ['name', 'fold']])),
        );

        return array_values(array_map(static fn (OdooStage $stage): int => $stage->id, array_filter($stages, static fn (OdooStage $stage): bool => $stage->isClosed())));
    }
}
