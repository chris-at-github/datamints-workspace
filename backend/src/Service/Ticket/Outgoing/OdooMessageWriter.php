<?php

declare(strict_types=1);

namespace App\Service\Ticket\Outgoing;

use App\Dto\Odoo\OdooRecord;
use App\Enum\MessageKind;
use App\Enum\TicketType;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRequestException;
use App\Service\Odoo\OdooClient;

/**
 * Every call that posts a note or a message to the customer in Odoo, or changes a note.
 */
final readonly class OdooMessageWriter
{
    // Odoo shows "(edited)" for it, its own interface adds the same element.
    private const string EDITED = '<span class="o-mail-Message-edited"></span>';

    /**
     * Posts a text and moves new attachments to the ticket. Without the customer only as a note. Only after an
     * OdooRejectedException or a rejected key it is certain that Odoo has nothing.
     *
     * @param MessageKind $kind          without a default, so a note is never sent to the customer by accident
     * @param list<int>   $attachmentIds
     * @param string|null $messageKey    a Message-Id to find the message again
     *
     * @return int the id of the message
     *
     * @throws OdooException
     */
    public function post(OdooClient $client, MessageKind $kind, TicketType $type, int $odooId, string $html, array $attachmentIds, ?string $messageKey = null): int
    {
        $answer = $client->call($type->getModel(), 'message_post', [
            'ids' => [$odooId],
            'body' => $html,
            // Without it Odoo shows the tags as text.
            'body_is_html' => true,
            'message_type' => 'comment',
            'subtype_xmlid' => $kind->getOdooSubtype(),
            'attachment_ids' => $attachmentIds,
            ...(null === $messageKey ? [] : ['message_id' => $messageKey]),
        ]);

        // Odoo returns the message as its id or as a list with one id.
        $id = \is_array($answer) ? $answer[0] ?? null : $answer;

        return \is_int($id) ? $id : throw new OdooRequestException('Odoo did not return the id of the message.');
    }

    /**
     * Replaces the text of a note, and nothing else.
     *
     * @throws OdooException
     */
    public function change(OdooClient $client, int $messageId, string $html): void
    {
        $client->call('mail.message', 'write', ['ids' => [$messageId], 'vals' => ['body' => $html.self::EDITED]]);
    }

    /**
     * @return int|null the id of the message, null if Odoo has no such message
     *
     * @throws OdooException
     */
    public function find(OdooClient $client, TicketType $type, int $odooId, string $messageKey): ?int
    {
        $records = OdooRecord::fromAnswer($client->call('mail.message', 'search_read', [
            'domain' => [['message_id', '=', $messageKey], ['model', '=', $type->getModel()], ['res_id', '=', $odooId]],
            'fields' => ['id'],
        ]));

        return ($records[0] ?? null)?->getId();
    }
}
