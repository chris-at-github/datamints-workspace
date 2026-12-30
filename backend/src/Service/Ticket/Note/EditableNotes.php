<?php

declare(strict_types=1);

namespace App\Service\Ticket\Note;

use App\Dto\Odoo\OdooMessage;
use App\Entity\User;

/**
 * Decides which messages of a ticket a user may change here: own internal notes, also those written in Odoo.
 */
final readonly class EditableNotes
{
    // Markdown would lose them. A mention is a link with the id of the person.
    private const string IMAGE_OR_MENTION = '~<img\b|\bdata-oe-model\b|\bo_mail_redirect\b~i';

    /**
     * @param list<OdooMessage> $messages
     *
     * @return list<int> ids of the messages the user may change
     */
    public function findIds(User $user, array $messages): array
    {
        return array_values(array_map(
            static fn (OdooMessage $message): int => $message->id,
            array_filter($messages, static fn (OdooMessage $message): bool => $message->internal
                && $message->isComment
                && $message->creatorId === $user->getOdooId()
                && !$message->hasRecipients
                // Odoo empties a deleted message.
                && '' !== trim(strip_tags($message->html))
                && 1 !== preg_match(self::IMAGE_OR_MENTION, $message->html)),
        ));
    }
}
