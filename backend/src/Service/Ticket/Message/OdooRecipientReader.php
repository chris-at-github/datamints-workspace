<?php

declare(strict_types=1);

namespace App\Service\Ticket\Message;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Odoo\OdooReference;
use App\Dto\Ticket\MessageRecipient;
use App\Enum\RecipientDelivery;
use App\Enum\TicketType;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRequestException;
use App\Service\Odoo\OdooClient;

/**
 * Reads who gets a message as Odoo decides it: followers who are subscribed to "Discussions", without the sender.
 */
final readonly class OdooRecipientReader
{
    /**
     * @return list<MessageRecipient> by name
     *
     * @throws OdooException
     */
    public function read(OdooClient $client, TicketType $type, int $odooId): array
    {
        $subtypeId = $this->findDiscussions($client);
        $senderId = $this->findPartnerOfSender($client);
        $partnerIds = [];

        foreach ($this->search($client, 'mail.followers', [['res_model', '=', $type->getModel()], ['res_id', '=', $odooId]], ['partner_id', 'subtype_ids']) as $follower) {
            $partner = $follower->getReference('partner_id');

            if ($partner instanceof OdooReference && $partner->id !== $senderId && \in_array($subtypeId, $follower->getIds('subtype_ids'), true)) {
                $partnerIds[] = $partner->id;
            }
        }

        if ([] === $partnerIds) {
            return [];
        }

        $inboxIds = $this->findPartnersWithInbox($client, $partnerIds);
        $recipients = array_map(static fn (OdooRecord $partner): MessageRecipient => new MessageRecipient(
            $partner->getId(),
            $partner->getString('name'),
            $partner->getString('email'),
            \in_array($partner->getId(), $inboxIds, true) ? RecipientDelivery::Inbox : RecipientDelivery::Email,
        ), $this->search($client, 'res.partner', [['id', 'in', $partnerIds]], ['name', 'email']));
        usort($recipients, static fn (MessageRecipient $first, MessageRecipient $second): int => [$first->name, $first->id] <=> [$second->name, $second->id]);

        return $recipients;
    }

    /**
     * Its name is translated, and only administrators may look it up by its technical name. It is the only visible
     * subtype for all kinds of records that followers have by default.
     */
    private function findDiscussions(OdooClient $client): int
    {
        $subtypes = $this->search($client, 'mail.message.subtype', [['res_model', '=', false], ['internal', '=', false], ['default', '=', true]], ['id']);

        return 1 === \count($subtypes) ? $subtypes[0]->getId() : throw new OdooRequestException('The subtype for messages to the customer is not clear.');
    }

    private function findPartnerOfSender(OdooClient $client): int
    {
        $user = $this->search($client, 'res.users', [['id', '=', $client->getUser()->id]], ['partner_id'])[0] ?? null;

        return $user?->getReference('partner_id')->id ?? throw new OdooRequestException('Odoo did not return the contact of the sender.');
    }

    /**
     * Only colleagues can choose to be notified within Odoo.
     *
     * @param list<int> $partnerIds
     *
     * @return list<int>
     */
    private function findPartnersWithInbox(OdooClient $client, array $partnerIds): array
    {
        return array_map(
            static fn (OdooRecord $user): int => $user->getReference('partner_id')->id ?? 0,
            $this->search($client, 'res.users', [['partner_id', 'in', $partnerIds], ['share', '=', false], ['notification_type', '=', 'inbox']], ['partner_id']),
        );
    }

    /**
     * @param list<array{string, string, mixed}> $domain
     * @param list<string>                       $fields
     *
     * @return list<OdooRecord>
     */
    private function search(OdooClient $client, string $model, array $domain, array $fields): array
    {
        return OdooRecord::fromAnswer($client->call($model, 'search_read', ['domain' => $domain, 'fields' => $fields]));
    }
}
