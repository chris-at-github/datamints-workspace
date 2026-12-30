<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooMessage;
use App\Dto\Odoo\OdooRecord;
use App\Enum\TicketType;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooClient;

/**
 * Reads the comments and emails of a ticket, without the messages Odoo writes itself.
 */
final readonly class OdooMessageReader
{
    /**
     * @return list<OdooMessage> the latest first
     *
     * @throws OdooException
     */
    public function findAll(OdooClient $client, TicketType $type, int $odooId): array
    {
        return $this->search($client, $type, $odooId, []);
    }

    /**
     * @throws OdooException
     */
    public function find(OdooClient $client, TicketType $type, int $odooId, int $messageId): ?OdooMessage
    {
        return $this->search($client, $type, $odooId, [['id', '=', $messageId]])[0] ?? null;
    }

    /**
     * @param list<array{string, string, mixed}> $conditions
     *
     * @return list<OdooMessage>
     */
    private function search(OdooClient $client, TicketType $type, int $odooId, array $conditions): array
    {
        $records = OdooRecord::fromAnswer($client->call('mail.message', 'search_read', [
            'domain' => [...$conditions, ['model', '=', $type->getModel()], ['res_id', '=', $odooId], ['message_type', 'in', ['comment', 'email']]],
            'fields' => OdooMessage::FIELDS,
            'order' => 'date desc, id desc',
        ]));

        if ([] === $records) {
            return [];
        }

        $internalSubtypeIds = array_map(
            static fn (OdooRecord $subtype): int => $subtype->getId(),
            OdooRecord::fromAnswer($client->call('mail.message.subtype', 'search_read', ['domain' => [['internal', '=', true]], 'fields' => ['id']])),
        );

        return array_map(static fn (OdooRecord $record): OdooMessage => OdooMessage::fromRecord($record, $internalSubtypeIds), $records);
    }
}
