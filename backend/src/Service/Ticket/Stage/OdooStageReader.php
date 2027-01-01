<?php

declare(strict_types=1);

namespace App\Service\Ticket\Stage;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Odoo\OdooReference;
use App\Dto\Odoo\OdooStage;
use App\Dto\Odoo\OdooTicketStage;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooClient;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads the stage of a ticket and the stages of its team or project.
 */
final readonly class OdooStageReader
{
    /**
     * @throws ApiProblemException if the ticket does not exist or the user may not read it
     * @throws OdooException
     */
    public function read(OdooClient $client, TicketType $type, int $odooId): OdooTicketStage
    {
        $ticket = OdooRecord::fromAnswer($client->call($type->getModel(), 'search_read', [
            'domain' => [['id', '=', $odooId]],
            'fields' => ['stage_id', 'completion_percentage', $type->getGroupField()],
            'context' => ['active_test' => false],
        ]))[0] ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'ticket_not_found', 'Odoo has no such ticket, or you may not read it.');
        $group = $ticket->getReference($type->getGroupField());

        return new OdooTicketStage(
            $ticket->getReference('stage_id'),
            $group instanceof OdooReference ? $this->findStages($client, $type, $group->id) : [],
            $ticket->getInt('completion_percentage'),
        );
    }

    /**
     * @return list<OdooStage>
     */
    private function findStages(OdooClient $client, TicketType $type, int $groupId): array
    {
        [$model, $groupField, $templateFields] = match ($type) {
            TicketType::Helpdesk => ['helpdesk.stage', 'team_ids', ['template_id', 'sms_template_id']],
            TicketType::Project => ['project.task.type', 'project_ids', ['mail_template_id', 'rating_template_id', 'sms_template_id']],
        };

        return array_map(
            static fn (OdooRecord $stage): OdooStage => new OdooStage(
                $stage->getId(),
                $stage->getString('name'),
                $stage->getBool('fold'),
                array_any($templateFields, static fn (string $field): bool => $stage->getReference($field) instanceof OdooReference),
            ),
            OdooRecord::fromAnswer($client->call($model, 'search_read', [
                'domain' => [[$groupField, 'in', [$groupId]]],
                'fields' => ['name', 'fold', ...$templateFields],
                'order' => 'sequence asc, id asc',
            ])),
        );
    }
}
