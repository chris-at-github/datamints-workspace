<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Odoo\OdooReference;
use App\Enum\TicketField;
use App\Enum\TicketType;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRequestException;
use App\Service\Odoo\OdooClient;

/**
 * Every call that writes tickets to Odoo.
 */
final readonly class OdooTicketWriter
{
    /**
     * Odoo reported an error only with an OdooRejectedException or a rejected key. After every other exception the
     * ticket may exist.
     *
     * @param array<array-key, mixed> $values
     *
     * @return int the record id
     *
     * @throws OdooException
     */
    public function create(OdooClient $client, TicketType $type, array $values): int
    {
        $ids = $client->call($type->getModel(), 'create', ['vals_list' => [$values]]);

        return \is_array($ids) && \is_int($ids[0] ?? null)
            ? $ids[0]
            : throw new OdooRequestException('Odoo did not return the id of the created ticket.');
    }

    /**
     * Odoo may set the sale order line only in its form. If it is empty, the one of the project is used.
     *
     * @throws OdooException
     */
    public function completeSaleLine(OdooClient $client, TicketType $type, int $odooId): void
    {
        $ticket = $this->read($client, $type->getModel(), $odooId, ['sale_line_id', 'project_id']);
        $project = $ticket?->getReference('project_id');

        if ($ticket?->getReference('sale_line_id') instanceof OdooReference || !$project instanceof OdooReference) {
            return;
        }

        $saleLine = $this->read($client, 'project.project', $project->id, ['sale_line_id'])?->getReference('sale_line_id');

        if ($saleLine instanceof OdooReference) {
            $client->call($type->getModel(), 'write', ['ids' => [$odooId], 'vals' => ['sale_line_id' => $saleLine->id]]);
        }
    }

    /**
     * Odoo computes the flag from the parent while creating and drops a value sent with it.
     *
     * @throws OdooException
     */
    public function showInProject(OdooClient $client, int $taskId): void
    {
        $client->call(TicketType::Project->getModel(), 'write', ['ids' => [$taskId], 'vals' => ['display_in_project' => true]]);
    }

    /**
     * @param array<string, string> $values as Odoo stores them, by the values of TicketField; fields left out stay as they are
     *
     * @throws OdooException
     */
    public function writeTexts(OdooClient $client, TicketType $type, int $odooId, array $values): void
    {
        $odooValues = [];

        foreach ($values as $field => $value) {
            $odooValues[TicketField::from($field)->getOdooField()] = '' === $value ? false : $value;
        }

        $client->call($type->getModel(), 'write', ['ids' => [$odooId], 'vals' => $odooValues]);
    }

    /**
     * @param list<string> $fields
     */
    private function read(OdooClient $client, string $model, int $id, array $fields): ?OdooRecord
    {
        return OdooRecord::fromAnswer($client->call($model, 'search_read', [
            'domain' => [['id', '=', $id]],
            'fields' => $fields,
            'context' => ['active_test' => false],
        ]))[0] ?? null;
    }
}
