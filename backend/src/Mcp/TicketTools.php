<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Dto\Ticket\TicketReference;
use App\Entity\McpCall;
use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\TicketType;
use App\Service\Ticket\File\OdooAttachmentReader;
use App\Service\Ticket\Markdown\TicketMarkdownWriter;
use App\Service\Ticket\ReleaseRequests;
use App\Service\Ticket\TicketMarkdown;
use App\Service\Ticket\TicketReleases;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Schema\Content\Content;
use Mcp\Schema\Content\ImageContent;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The tools Claude Code reads released tickets with.
 */
final readonly class TicketTools
{
    public function __construct(
        private McpToolRunner $runner,
        private TicketReleases $releases,
        private ReleaseRequests $requests,
        private TicketMarkdown $markdown,
        private OdooAttachmentReader $attachmentReader,
        #[Autowire(env: 'FRONTEND_URL')]
        private string $frontendUrl,
    ) {
    }

    /**
     * @return array{user: string, tickets: list<array{type: string, number: string, title: string, group: string}>}
     */
    #[McpTool(name: 'list_released_tickets', description: 'Lists the Odoo tickets the user has released for you.', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function listReleased(): array
    {
        return $this->runner->run(fn (User $user): array => ['user' => $user->getName(), 'tickets' => array_map($this->toEntryRow(...), $this->releases->findAll($user))]);
    }

    /**
     * @param string          $number Ticket number as written, e.g. "O-8797" or "8797"
     * @param TicketType|null $type   Only needed if you know that you need the helpdesk ticket or the project task
     *
     * @return array{status: string, tickets: list<array{type: string, number: string, title: string, group: string}>, url: string}
     */
    #[McpTool(
        name: 'request_ticket_release',
        description: 'Asks the user to release an Odoo ticket for you. "pending": tell the user which ticket you asked for and where to answer, then wait for them instead of asking again. "rejected": the user does not want you to read it, go on without it.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function requestRelease(string $number, ?TicketType $type = null): array
    {
        return $this->runner->runLogged('request_ticket_release', $number, function (User $user, McpCall $call) use ($number, $type): array {
            $answer = $this->requests->ask($user, $number, $type);
            $call->setResult($answer->status->value);

            return ['status' => $answer->status->value, 'tickets' => array_map($this->toRow(...), $answer->tickets), 'url' => rtrim($this->frontendUrl, '/').'/tickets'];
        });
    }

    /**
     * @param string          $number Ticket number as written, e.g. "O-8797" or "8797"
     * @param TicketType|null $type   Only needed if a helpdesk ticket and a project task share the number
     */
    #[McpTool(
        name: 'read_ticket',
        description: 'Reads a released Odoo ticket: descriptions, parent and subtasks, attachments, recent changes of the user and the latest messages.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function read(string $number, ?TicketType $type = null): string
    {
        return $this->runner->runWithTicket('read_ticket', $number, $type, fn (User $user, TicketEntry $entry): string => $this->markdown->getTicket($user, $entry->getTicket()));
    }

    /**
     * @param string          $number Ticket number as written, e.g. "O-8797" or "8797"
     * @param int             $before Id of a message, the older ones are returned
     * @param TicketType|null $type   Only needed if a helpdesk ticket and a project task share the number
     */
    #[McpTool(
        name: 'read_ticket_messages',
        description: 'Reads older messages of a released Odoo ticket. Only needed if read_ticket says that messages are left out.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function readMessages(string $number, int $before, ?TicketType $type = null): string
    {
        return $this->runner->runWithTicket('read_ticket_messages', $number, $type, fn (User $user, TicketEntry $entry): string => $this->markdown->getOlderMessages($user, $entry->getTicket(), $before));
    }

    /**
     * @param string          $number     Ticket number as written, e.g. "O-8797" or "8797"
     * @param int             $attachment Id of the attachment as listed by read_ticket
     * @param TicketType|null $type       Only needed if a helpdesk ticket and a project task share the number
     *
     * @return list<Content>
     */
    #[McpTool(
        name: 'read_ticket_attachment',
        description: 'Reads an attachment of a released Odoo ticket: images and text files. For all other files it only tells name, type and size.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function readAttachment(string $number, int $attachment, ?TicketType $type = null): array
    {
        return $this->runner->runWithTicket('read_ticket_attachment', $number, $type, function (User $user, TicketEntry $entry) use ($attachment): array {
            $file = $this->attachmentReader->read($user, $entry->getTicket()->getType(), $entry->getTicket()->getOdooId(), $attachment);
            $description = \sprintf("%s\n\n%s (%s, %d bytes)", TicketMarkdownWriter::NOTICE, $file->name, $file->mimeType, $file->size);

            return match (true) {
                null !== $file->image => [new TextContent($description), new ImageContent($file->image, $file->mimeType)],
                null !== $file->text => [new TextContent(\sprintf("%s%s\n\n%s", $description, $file->isCut ? ', only the beginning' : '', $file->text))],
                default => [new TextContent($description."\n\nThis file cannot be read here, the user finds it in Odoo.")],
            };
        });
    }

    /**
     * @return array{type: string, number: string, title: string, group: string}
     */
    private function toEntryRow(TicketEntry $entry): array
    {
        return $this->toRow(TicketReference::fromTicket($entry->getTicket()));
    }

    /**
     * @return array{type: string, number: string, title: string, group: string}
     */
    private function toRow(TicketReference $ticket): array
    {
        return ['type' => $ticket->type->value, 'number' => $ticket->number, 'title' => $ticket->title, 'group' => $ticket->group];
    }
}
