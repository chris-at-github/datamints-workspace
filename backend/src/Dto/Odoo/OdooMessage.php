<?php

declare(strict_types=1);

namespace App\Dto\Odoo;

/**
 * A comment or email on a ticket exactly as Odoo stores it.
 */
final readonly class OdooMessage
{
    // The fields to read from "mail.message".
    public const array FIELDS = ['date', 'author_id', 'email_from', 'body', 'message_type', 'subtype_id', 'is_internal', 'attachment_ids', 'create_uid', 'partner_ids'];

    /**
     * @param list<int> $attachmentIds
     */
    private function __construct(
        public int $id,
        public \DateTimeImmutable $date,
        public string $author,
        public string $html,
        // The customer cannot see it.
        public bool $internal,
        public array $attachmentIds,
        // Written in Odoo or here, not received as an email.
        public bool $isComment,
        // Odoo user who wrote it.
        public ?int $creatorId,
        // Sent to certain people, e.g. somebody who is mentioned.
        public bool $hasRecipients,
    ) {
    }

    /**
     * @param list<int> $internalSubtypeIds
     */
    public static function fromRecord(OdooRecord $record, array $internalSubtypeIds): self
    {
        return new self(
            $record->getId(),
            $record->getDate('date'),
            $record->getReference('author_id')->name ?? $record->getString('email_from'),
            $record->getString('body'),
            $record->getBool('is_internal') || \in_array($record->getReference('subtype_id')?->id, $internalSubtypeIds, true),
            $record->getIds('attachment_ids'),
            'comment' === $record->getString('message_type'),
            $record->getReference('create_uid')?->id,
            [] !== $record->getIds('partner_ids'),
        );
    }

    /**
     * Identifies the version of the text. Whoever changes it names the version they have seen.
     */
    public function getHash(): string
    {
        return hash('sha256', $this->html);
    }
}
