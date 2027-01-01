<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Dto\Ticket\CustomerMessageDetails;
use App\Entity\McpCall;
use App\Entity\Ticket;
use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\KnownStage;
use App\Enum\OutgoingState;
use App\Enum\TicketType;
use App\Service\Ticket\Assistant\AssistantMessages;
use App\Service\Ticket\Markdown\MessageMarkdownWriter;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The tools the assistant prepares messages to customers with. There is none to send or discard them.
 */
final readonly class CustomerMessageTools
{
    private const array STAGES = ['unchanged', 'in_progress', 'acceptance', 'waiting'];

    public function __construct(
        private McpToolRunner $runner,
        private AssistantMessages $messages,
        private MessageMarkdownWriter $markdownWriter,
        #[Autowire(env: 'FRONTEND_URL')]
        private string $frontendUrl,
    ) {
    }

    /**
     * @param string          $number Ticket number as written, e.g. "O-8797" or "8797"
     * @param TicketType|null $type   Only needed if a helpdesk ticket and a project task share the number
     */
    #[McpTool(
        name: 'read_customer_message',
        description: 'Reads the draft of a message to the customer of a released Odoo ticket, with the version change_customer_message needs. Also without a draft it tells the sender, the recipients and the stages you can propose.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function read(string $number, ?TicketType $type = null): string
    {
        return $this->runner->runWithTicket('read_customer_message', $number, $type, fn (User $user, TicketEntry $entry): string => $this->markdownWriter->write($this->messages->prepare($user, $entry->getTicket()), $this->getUrl($entry->getTicket())));
    }

    /**
     * @param string          $number                    Ticket number as written, e.g. "O-8797" or "8797"
     * @param string          $text                      Markdown, in German, from the greeting to the closing
     * @param list<int>       $attachments               Ids of attachments of the ticket from read_ticket that go out with the message
     * @param bool            $acceptInternalAttachments Only if the user named these files: the customer does not have attachments of internal notes
     * @param string          $stage                     Your proposal for the stage after sending. The user decides when they send
     * @param TicketType|null $type                      Only needed if a helpdesk ticket and a project task share the number
     *
     * @return array{version: int, state: string, url: string}
     */
    #[McpTool(
        name: 'create_customer_message',
        description: 'Prepares a message to the customer of a released Odoo ticket as a draft in the workspace. Nothing is sent and no stage changes: only the user can send it, so give them the link. Follow the rules of get_writing_rules for "message". A ticket has one draft. The same call is not carried out twice, so repeat it unchanged if it failed.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function create(
        string $number,
        string $text,
        #[Schema(items: ['type' => 'integer'])]
        array $attachments = [],
        bool $acceptInternalAttachments = false,
        #[Schema(enum: self::STAGES)]
        string $stage = 'unchanged',
        ?TicketType $type = null,
    ): array {
        return $this->runner->runWriting('create_customer_message', $number, $type, fn (User $user, TicketEntry $entry): array => $this->describe(
            $this->messages->create($entry, $text, $attachments, $acceptInternalAttachments, KnownStage::tryFrom($stage)),
            $entry->getTicket(),
        ));
    }

    /**
     * @param string          $number                    Ticket number as written, e.g. "O-8797" or "8797"
     * @param int             $version                   Version of the draft from read_customer_message
     * @param string|null     $text                      The whole new text as Markdown, in German. Leave it out to keep the text
     * @param list<int>|null  $attachments               All attachments of the ticket that go out with the message. Leave it out to keep them
     * @param bool            $acceptInternalAttachments Only if the user named these files: the customer does not have attachments of internal notes
     * @param string|null     $stage                     Your proposal for the stage after sending. Leave it out to keep it
     * @param TicketType|null $type                      Only needed if a helpdesk ticket and a project task share the number
     *
     * @return array{version: int, state: string, url: string}
     */
    #[McpTool(
        name: 'change_customer_message',
        description: 'Changes the draft of a message to the customer, everything in one step: the user can only take back your last call. Change a draft the user wrote or changed only if they ask for it.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function change(
        string $number,
        int $version,
        ?string $text = null,
        #[Schema(items: ['type' => 'integer'])]
        ?array $attachments = null,
        bool $acceptInternalAttachments = false,
        #[Schema(enum: [...self::STAGES, null])]
        ?string $stage = null,
        ?TicketType $type = null,
    ): array {
        return $this->runner->runWriting('change_customer_message', $number, $type, function (User $user, TicketEntry $entry, McpCall $call) use ($version, $text, $attachments, $acceptInternalAttachments, $stage): array {
            $call->setDetails(array_keys(array_filter(['text' => null !== $text, 'attachments' => null !== $attachments, 'stage' => null !== $stage])));

            return $this->describe(
                $this->messages->change($user, $entry->getTicket(), $version, $text, $attachments, $acceptInternalAttachments, null !== $stage, KnownStage::tryFrom($stage ?? '')),
                $entry->getTicket(),
            );
        });
    }

    /**
     * @return array{version: int, state: string, url: string}
     */
    private function describe(CustomerMessageDetails $message, Ticket $ticket): array
    {
        return [
            'version' => $message->version,
            // After a repeated call it can be sent already.
            'state' => match ($message->state) {
                OutgoingState::Waiting => 'draft',
                OutgoingState::Posted => 'sent by the user',
                default => 'being sent or not confirmed',
            },
            'url' => $this->getUrl($ticket),
        ];
    }

    private function getUrl(Ticket $ticket): string
    {
        return \sprintf('%s/tickets/%s/%d', rtrim($this->frontendUrl, '/'), $ticket->getType()->value, $ticket->getOdooId());
    }
}
