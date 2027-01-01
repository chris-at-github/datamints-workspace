<?php

declare(strict_types=1);

namespace App\Service\Ticket\Markdown;

use App\Dto\Ticket\CustomerMessageDetails;
use App\Dto\Ticket\MessagePreparation;
use App\Dto\Ticket\WaitingFile;
use App\Enum\KnownStage;
use App\Enum\OutgoingState;

/**
 * Writes what the assistant needs for a message to the customer.
 */
final readonly class MessageMarkdownWriter
{
    public function __construct(
        private ClaudeTextCleaner $cleaner,
    ) {
    }

    public function write(MessagePreparation $preparation, string $url): string
    {
        $message = $preparation->message;
        $facts = [
            '- Sender: '.$preparation->sender,
            '- Recipients: '.([] === $preparation->recipients ? 'nobody. Tell the user, they can add followers in Odoo' : implode(', ', $preparation->recipients)),
            '- Current stage: '.('' === $preparation->stage ? 'none' : $preparation->stage),
            '- Stages you can propose: '.([] === $preparation->possibleStages ? 'none' : implode(', ', array_map(static fn (KnownStage $stage): string => \sprintf('%s (%s)', $stage->value, $stage->getOdooName()), $preparation->possibleStages))),
            '- Link: '.$url,
        ];

        if (!$message instanceof CustomerMessageDetails) {
            return implode("\n\n", [TicketMarkdownWriter::NOTICE, '# No message draft', implode("\n", $facts)]);
        }

        return implode("\n\n", [
            TicketMarkdownWriter::NOTICE,
            '# Message draft (not sent)',
            implode("\n", [
                '- Version for change_customer_message: '.$message->version,
                '- State: '.(OutgoingState::Waiting === $message->state ? 'open' : 'cannot be changed, it is being sent or not confirmed by Odoo'),
                '- Last changed by: '.($message->lastChangedByAssistant ? 'you' : 'the user. Change it only if they ask for it'),
                '- Chosen attachments of the ticket: '.([] === $message->attachmentIds ? 'none' : implode(', ', $message->attachmentIds)),
                '- New files: '.([] === $message->files ? 'none' : implode(', ', array_map(static fn (WaitingFile $file): string => $file->name, $message->files))),
                '- Proposed stage: '.($message->proposedStage->value ?? 'unchanged'),
                ...$facts,
            ]),
            '## Text',
            $this->cleaner->clean($message->text),
        ]);
    }
}
