<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooGroup;
use App\Dto\Odoo\OdooRecord;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooClient;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds helpdesk teams and projects in Odoo.
 */
final readonly class OdooGroupReader
{
    /**
     * Teams by name, active projects by name or customer.
     *
     * @return list<OdooGroup>
     *
     * @throws OdooException
     */
    public function search(OdooClient $client, TicketType $type, string $query, int $limit): array
    {
        return $this->read($client, $type, $this->getDomain($type, $query), $limit);
    }

    /**
     * @throws OdooException
     */
    public function count(OdooClient $client, TicketType $type, string $query): int
    {
        $count = $client->call($type->getGroupModel(), 'search_count', ['domain' => $this->getDomain($type, $query)]);

        return \is_int($count) ? $count : 0;
    }

    /**
     * @throws ApiProblemException if the group does not exist or the user may not read it
     * @throws OdooException
     */
    public function get(OdooClient $client, TicketType $type, int $odooId): OdooGroup
    {
        return $this->read($client, $type, [['id', '=', $odooId]], 1)[0]
            ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'group_not_found', 'Odoo has no such team or project, or you may not read it.');
    }

    /**
     * @param list<mixed> $domain
     *
     * @return list<OdooGroup>
     */
    private function read(OdooClient $client, TicketType $type, array $domain, int $limit): array
    {
        $records = OdooRecord::fromAnswer($client->call($type->getGroupModel(), 'search_read', [
            'domain' => $domain,
            'fields' => TicketType::Project === $type ? ['name', 'partner_id'] : ['name'],
            'order' => 'name',
            'limit' => $limit,
        ]));

        return array_map(
            static fn (OdooRecord $record): OdooGroup => new OdooGroup($type, $record->getId(), $record->getString('name'), $record->getReference('partner_id')->name ?? ''),
            $records,
        );
    }

    /**
     * @return list<mixed>
     */
    private function getDomain(TicketType $type, string $query): array
    {
        return match ($type) {
            TicketType::Helpdesk => [['name', 'ilike', $query]],
            TicketType::Project => [['active', '=', true], '|', ['name', 'ilike', $query], ['partner_id.name', 'ilike', $query]],
        };
    }
}
