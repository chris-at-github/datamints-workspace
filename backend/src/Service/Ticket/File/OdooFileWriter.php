<?php

declare(strict_types=1);

namespace App\Service\Ticket\File;

use App\Dto\Odoo\OdooRecord;
use App\Enum\TicketType;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRequestException;
use App\Service\Odoo\OdooClient;

/**
 * Every call that brings files to Odoo.
 */
final readonly class OdooFileWriter
{
    // Files of this model belong to a message that is still being written. Nobody else sees them, message_post moves them
    // to the ticket, and Odoo deletes them after a day if that never happens.
    private const string COMPOSER = 'mail.compose.message';

    // The whole duration of a call, because Odoo is silent while it receives the file.
    private const int UPLOAD_IDLE_SECONDS = 30;

    /**
     * @return int the id of the attachment, which does not belong to a ticket yet
     *
     * @throws OdooException
     */
    public function create(OdooClient $client, string $name, string $mimeType, string $content): int
    {
        $ids = $client->call('ir.attachment', 'create', [
            'vals_list' => [['name' => $name, 'mimetype' => $mimeType, 'datas' => base64_encode($content), 'res_model' => self::COMPOSER, 'res_id' => 0]],
        ], self::UPLOAD_IDLE_SECONDS);

        return \is_array($ids) && \is_int($ids[0] ?? null)
            ? $ids[0]
            : throw new OdooRequestException('Odoo did not return the id of the created attachment.');
    }

    /**
     * Moves the attachments to the ticket with an internal note. Only after an OdooRejectedException or a rejected key it
     * is certain that there is no note.
     *
     * @param list<int> $attachmentIds
     *
     * @throws OdooException
     */
    public function postNote(OdooClient $client, TicketType $type, int $odooId, array $attachmentIds): void
    {
        $answer = $client->call($type->getModel(), 'message_post', [
            'ids' => [$odooId],
            'body' => 'Files added',
            'message_type' => 'comment',
            'subtype_xmlid' => 'mail.mt_note',
            'attachment_ids' => $attachmentIds,
        ]);

        // Odoo returns the message as its id or as a list with one id.
        if (!\is_int(\is_array($answer) ? $answer[0] ?? null : $answer)) {
            throw new OdooRequestException('Odoo did not return the id of the note.');
        }
    }

    /**
     * @param list<int> $attachmentIds
     *
     * @return array<int, bool> whether the attachment belongs to the ticket by its id, without the attachments Odoo no longer has
     *
     * @throws OdooException
     */
    public function locate(OdooClient $client, TicketType $type, int $odooId, array $attachmentIds): array
    {
        $records = OdooRecord::fromAnswer($client->call('ir.attachment', 'search_read', [
            'domain' => [['id', 'in', $attachmentIds]],
            'fields' => ['res_model', 'res_id'],
        ]));
        $locations = [];

        foreach ($records as $record) {
            $locations[$record->getId()] = $type->getModel() === $record->getString('res_model') && $odooId === $record->getInt('res_id');
        }

        return $locations;
    }
}
