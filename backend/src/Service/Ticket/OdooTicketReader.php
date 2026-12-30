<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Odoo\OdooTicket;
use App\Dto\Odoo\OdooTicketTexts;
use App\Enum\TicketField;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooClient;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds helpdesk tickets and project tasks in Odoo.
 */
final readonly class OdooTicketReader
{
    private const int RECENT_LIMIT = 20;
    private const int GROUP_LIMIT = 100;
    // The clocks of the two servers can differ.
    private const string CLOCK_TOLERANCE = '-2 minutes';

    /**
     * Includes archived tickets. Odoo leaves out tickets that do not exist or that the user may not read.
     *
     * @param list<int> $odooIds
     *
     * @return list<OdooTicket>
     *
     * @throws OdooException
     */
    public function findByIds(OdooClient $client, TicketType $type, array $odooIds): array
    {
        return $this->search($client, $type, [['id', 'in', $odooIds]], includeArchived: true);
    }

    /**
     * @throws ApiProblemException if the ticket does not exist or the user may not read it
     * @throws OdooException
     */
    public function get(OdooClient $client, TicketType $type, int $odooId): OdooTicket
    {
        return $this->findByIds($client, $type, [$odooId])[0]
            ?? throw $this->createNotFoundException();
    }

    /**
     * @throws ApiProblemException if the ticket does not exist or the user may not read it
     * @throws OdooException
     */
    public function getTexts(OdooClient $client, TicketType $type, int $odooId): OdooTicketTexts
    {
        $records = OdooRecord::fromAnswer($client->call($type->getModel(), 'search_read', [
            'domain' => [['id', '=', $odooId]],
            'fields' => array_map(static fn (TicketField $field): string => $field->getOdooField(), TicketField::cases()),
            'context' => ['active_test' => false],
        ]));

        return OdooTicketTexts::fromRecord($records[0] ?? throw $this->createNotFoundException());
    }

    /**
     * A helpdesk ticket and a project task can have the same number.
     *
     * @return list<OdooTicket>
     *
     * @throws OdooException
     */
    public function findByNumber(OdooClient $client, int $number): array
    {
        return [
            ...$this->search($client, TicketType::Project, [['id', '=', $number]], includeArchived: true),
            ...$this->search($client, TicketType::Helpdesk, [['ticket_ref', '=', (string) $number]], includeArchived: true),
        ];
    }

    /**
     * Open tickets of both types that are assigned to the user, the latest change first.
     *
     * @return list<OdooTicket>
     *
     * @throws OdooException
     */
    public function findRecentlyWorked(OdooClient $client, int $odooUserId): array
    {
        $tickets = [];

        foreach (TicketType::cases() as $type) {
            $domain = [...$this->getOpenDomain($type), $this->getAssignedCondition($type, $odooUserId)];
            $tickets = [...$tickets, ...$this->search($client, $type, $domain, self::RECENT_LIMIT)];
        }

        usort($tickets, static fn (OdooTicket $first, OdooTicket $second): int => $second->changedAt <=> $first->changedAt);

        return \array_slice($tickets, 0, self::RECENT_LIMIT);
    }

    /**
     * @param int|null $assignedTo id of an Odoo user, null for the tickets of all users
     *
     * @return list<OdooTicket>
     *
     * @throws OdooException
     */
    public function findOpenInGroup(OdooClient $client, TicketType $type, int $groupId, ?int $assignedTo): array
    {
        $domain = [[$type->getGroupField(), '=', $groupId], ...$this->getOpenDomain($type)];

        if (null !== $assignedTo) {
            $domain[] = $this->getAssignedCondition($type, $assignedTo);
        }

        return $this->search($client, $type, $domain, self::GROUP_LIMIT);
    }

    /**
     * @return list<OdooTicket>
     *
     * @throws OdooException
     */
    public function findSubtasks(OdooClient $client, int $taskId): array
    {
        return $this->search($client, TicketType::Project, [['parent_id', '=', $taskId]], order: 'id asc');
    }

    /**
     * Tickets a user created since a time, with a certain title and place.
     *
     * @param int|null $groupId only used without a parent
     *
     * @return list<OdooTicket>
     *
     * @throws OdooException
     */
    public function findCreatedBy(OdooClient $client, TicketType $type, int $odooUserId, string $title, ?int $parentId, ?int $groupId, \DateTimeImmutable $since): array
    {
        return $this->search($client, $type, [
            ['create_uid', '=', $odooUserId],
            ['create_date', '>=', $since->modify(self::CLOCK_TOLERANCE)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')],
            ['name', '=', $title],
            null === $parentId ? [$type->getGroupField(), '=', $groupId] : ['parent_id', '=', $parentId],
        ], includeArchived: true);
    }

    private function createNotFoundException(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_NOT_FOUND, 'ticket_not_found', 'Odoo has no such ticket, or you may not read it.');
    }

    /**
     * @param list<array{string, string, mixed}> $domain
     *
     * @return list<OdooTicket>
     */
    private function search(OdooClient $client, TicketType $type, array $domain, ?int $limit = null, bool $includeArchived = false, string $order = 'write_date desc'): array
    {
        $parameters = [
            'domain' => $domain,
            'fields' => ['name', 'stage_id', 'write_date', $type->getGroupField(), TicketType::Helpdesk === $type ? 'ticket_ref' : 'parent_id'],
            'order' => $order,
        ];

        if (null !== $limit) {
            $parameters['limit'] = $limit;
        }

        if ($includeArchived) {
            $parameters['context'] = ['active_test' => false];
        }

        return array_map(
            static fn (OdooRecord $record): OdooTicket => OdooTicket::fromRecord($type, $record),
            OdooRecord::fromAnswer($client->call($type->getModel(), 'search_read', $parameters)),
        );
    }

    /**
     * @return list<array{string, string, mixed}>
     */
    private function getOpenDomain(TicketType $type): array
    {
        return match ($type) {
            TicketType::Helpdesk => [['stage_id.fold', '=', false]],
            TicketType::Project => [['state', 'not in', ['1_done', '1_canceled']]],
        };
    }

    /**
     * @return array{string, string, mixed}
     */
    private function getAssignedCondition(TicketType $type, int $odooUserId): array
    {
        return match ($type) {
            TicketType::Helpdesk => ['user_id', '=', $odooUserId],
            TicketType::Project => ['user_ids', 'in', [$odooUserId]],
        };
    }
}
