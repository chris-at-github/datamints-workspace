<?php

declare(strict_types=1);

namespace App\Service\Ticket\File;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Ticket\AttachmentContent;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooAccount;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads images and text files of a ticket. Everything else is only described.
 */
final readonly class OdooAttachmentReader
{
    private const int MAX_FILE_SIZE = 5 * 1024 * 1024;
    private const int MAX_TEXT_SIZE = 100 * 1024;

    // What Claude can look at.
    private const array IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private const array TEXT_TYPES = [
        'application/javascript', 'application/json', 'application/sql', 'application/x-httpd-php', 'application/x-sh', 'application/x-yaml',
        'application/xml', 'application/yaml', 'image/svg+xml', 'message/rfc822',
    ];

    public function __construct(
        private OdooAccount $odooAccount,
    ) {
    }

    /**
     * @throws ApiProblemException if the attachment does not belong to the ticket
     * @throws OdooException
     */
    public function read(User $user, TicketType $type, int $odooId, int $attachmentId): AttachmentContent
    {
        $client = $this->odooAccount->createClient($user);
        $record = OdooRecord::fromAnswer($client->call('ir.attachment', 'search_read', [
            'domain' => [['id', '=', $attachmentId], ['res_model', '=', $type->getModel()], ['res_id', '=', $odooId]],
            'fields' => ['name', 'mimetype', 'file_size'],
        ]))[0] ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'attachment_not_found', \sprintf('The ticket has no attachment %d.', $attachmentId));

        $name = $record->getString('name');
        $mimeType = $record->getString('mimetype');
        $size = $record->getInt('file_size');
        $isImage = \in_array($mimeType, self::IMAGE_TYPES, true);
        $isText = str_starts_with($mimeType, 'text/') || \in_array($mimeType, self::TEXT_TYPES, true);
        $description = new AttachmentContent($name, $mimeType, $size);

        if ($size > self::MAX_FILE_SIZE || !$isImage && !$isText) {
            return $description;
        }

        $data = OdooRecord::fromAnswer($client->call('ir.attachment', 'read', ['ids' => [$attachmentId], 'fields' => ['datas']]))[0] ?? null;
        $content = base64_decode($data?->getString('datas') ?? '', true);

        if (false === $content || '' === $content) {
            return $description;
        }

        if ($isImage) {
            // A broken image or a wrong type would be refused later and end the session of Claude.
            $actualType = (string) new \finfo(\FILEINFO_MIME_TYPE)->buffer($content);

            return \in_array($actualType, self::IMAGE_TYPES, true) ? new AttachmentContent($name, $actualType, $size, image: base64_encode($content)) : $description;
        }

        return new AttachmentContent($name, $mimeType, $size, text: $this->toText($content), isCut: \strlen($content) > self::MAX_TEXT_SIZE);
    }

    /**
     * Files from Windows programs often have another encoding.
     */
    private function toText(string $content): string
    {
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        // Never in the middle of a character.
        return mb_strcut($content, 0, self::MAX_TEXT_SIZE, 'UTF-8');
    }
}
