<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Dto\Ticket\PreparedUpload;
use App\Entity\TicketDraft;
use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\Assistant\AssistantMessages;
use App\Service\Ticket\File\FileUploads;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\HttpFoundation\Response;

/**
 * The tool Claude Code sends files with.
 */
final readonly class FileTools
{
    public function __construct(
        private McpToolRunner $runner,
        private FileUploads $uploads,
        private AssistantMessages $messages,
        private OdooConfiguration $configuration,
    ) {
    }

    /**
     * @param int|null        $draft              Id of the draft that gets the file
     * @param string|null     $number             Instead of a draft: number of the released ticket you want to post a note with the file to
     * @param bool            $forCustomerMessage With a number: the file goes to the message draft of the ticket instead of a note, so the customer gets it once the user sends the message
     * @param TicketType|null $type               Only needed if a helpdesk ticket and a project task share the number
     *
     * @return array{upload: int, command: string, expiresAt: string}
     */
    #[McpTool(
        name: 'prepare_upload',
        description: 'Gives you a command that sends one file to a draft, to the message draft of a released ticket, or to a released ticket for a note. Replace PATH with the path of the file, write " and \\ in it as \\" and \\\\, and run the command within 10 minutes. It works once. For a note, then pass the number "upload" to post_note. Only send files the user named or you created in this session, never credentials.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false),
    )]
    public function prepareUpload(?int $draft = null, ?string $number = null, bool $forCustomerMessage = false, ?TicketType $type = null): array
    {
        return match (true) {
            null !== $draft && null === $number => $this->runner->runWithDraft('prepare_upload', $draft, true, fn (User $user, TicketDraft $draft): array => $this->describe($this->uploads->prepare($user, $draft))),
            null === $draft && null !== $number => $this->runner->runWriting('prepare_upload', $number, $type, function (User $user, TicketEntry $entry) use ($forCustomerMessage): array {
                // Stays in the workspace until the user sends it.
                if ($forCustomerMessage) {
                    return $this->describe($this->uploads->prepare($user, $this->messages->getOpen($user, $entry->getTicket())));
                }

                $this->configuration->requireWriting();

                return $this->describe($this->uploads->prepare($user, $entry->getTicket()));
            }),
            default => $this->runner->run(static fn (): never => throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'change_incomplete', 'Pass either a draft or the number of a ticket.')),
        };
    }

    /**
     * @return array{upload: int, command: string, expiresAt: string}
     */
    private function describe(PreparedUpload $upload): array
    {
        return ['upload' => $upload->id, 'command' => $upload->command, 'expiresAt' => $upload->expiresAt->format(\DATE_ATOM)];
    }
}
