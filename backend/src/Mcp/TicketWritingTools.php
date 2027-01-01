<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Dto\Ticket\ChosenStage;
use App\Dto\Ticket\TicketPassage;
use App\Entity\McpCall;
use App\Entity\TicketEntry;
use App\Entity\TicketRevision;
use App\Entity\User;
use App\Enum\FormattingLoss;
use App\Enum\StageProblem;
use App\Enum\TicketCreationWarning;
use App\Enum\TicketField;
use App\Enum\TicketType;
use App\Enum\WritingTask;
use App\Exception\ApiProblemException;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\Claude\ClaudeNotes;
use App\Service\Ticket\Claude\ClaudeSubtasks;
use App\Service\Ticket\Claude\ClaudeTicketChanges;
use App\Service\Ticket\Claude\TextVersion;
use App\Service\Ticket\Markdown\TicketMarkdownWriter;
use App\Service\Ticket\PromptReader;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\HttpFoundation\Response;

/**
 * The tools Claude Code writes to released tickets with.
 */
final readonly class TicketWritingTools
{
    public function __construct(
        private McpToolRunner $runner,
        private PromptReader $promptReader,
        private ClaudeNotes $notes,
        private ClaudeTicketChanges $changes,
        private ClaudeSubtasks $subtasks,
        private OdooConfiguration $configuration,
    ) {
    }

    /**
     * @param WritingTask $kind What you are going to write
     */
    #[McpTool(
        name: 'get_writing_rules',
        description: 'The rules for a text in Odoo. Read them once before your first text of a kind, and follow them.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function getRules(WritingTask $kind): string
    {
        return $this->runner->run(fn (): string => $this->promptReader->read('claude/'.$kind->value));
    }

    /**
     * @param string          $number    Ticket number as written, e.g. "O-8797" or "8797"
     * @param string          $text      Markdown, in German
     * @param TicketType|null $type      Only needed if a helpdesk ticket and a project task share the number
     * @param list<int>       $files     Numbers of uploads from prepare_upload, after the files were sent
     * @param int|null        $stage     Id of the stage the ticket gets afterwards, from read_ticket. Only if the user asked for it or agreed in the chat
     * @param int|null        $seenStage Together with stage: id of the current stage from read_ticket
     *
     * @return array{message: int, stage?: string|null, stageChanged?: bool, hint?: string}
     */
    #[McpTool(
        name: 'post_note',
        description: 'Posts an internal note to a released Odoo ticket, invisible to the customer. Follow the rules of get_writing_rules for "note". The same text is never posted twice, so repeat it unchanged, with the same files and stage, if a call failed.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function postNote(string $number, string $text, ?TicketType $type = null, #[Schema(items: ['type' => 'integer'])] array $files = [], ?int $stage = null, ?int $seenStage = null): array
    {
        return $this->runner->runWriting('post_note', $number, $type, function (User $user, TicketEntry $entry, McpCall $call) use ($text, $files, $stage, $seenStage): array {
            if ((null === $stage) !== (null === $seenStage)) {
                throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'change_incomplete', 'Pass stage and seenStage together.');
            }

            $note = $this->notes->post($entry, $text, $files, null === $stage ? null : new ChosenStage($stage, $seenStage));

            if (null === $stage) {
                return ['message' => $note->message];
            }

            $call->setDetails($note->hasChosenStage ? ['stage'] : []);

            return [
                'message' => $note->message,
                'stage' => $note->stage,
                'stageChanged' => $note->hasChosenStage,
                ...($note->hasChosenStage ? [] : ['hint' => match ($note->stageProblem) {
                    StageProblem::ChangedMeanwhile => 'The note is posted. Somebody else changed the stage meanwhile, so it stays. Tell the user.',
                    StageProblem::Unavailable => 'The note is posted, but the ticket can no longer go to this stage. Tell the user.',
                    default => 'The note is posted, but the ticket is not in the chosen stage. This is not tried again. Tell the user, they can change it in Odoo.',
                }]),
            ];
        });
    }

    /**
     * @param string          $number  Ticket number as written, e.g. "O-8797" or "8797"
     * @param int             $message Id of the note as listed by read_ticket
     * @param TicketType|null $type    Only needed if a helpdesk ticket and a project task share the number
     */
    #[McpTool(
        name: 'read_note',
        description: 'Reads an internal note that can be changed, with the version change_note needs.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function readNote(string $number, int $message, ?TicketType $type = null): string
    {
        return $this->runner->runWithTicket('read_note', $number, $type, function (User $user, TicketEntry $entry) use ($message): string {
            $note = $this->notes->read($user, $entry->getTicket(), $message);
            $losses = array_map(static fn (FormattingLoss $loss): string => str_replace('_', ' ', $loss->value), $note->losses);

            return implode("\n\n", array_filter([
                TicketMarkdownWriter::NOTICE,
                'Version: '.TextVersion::fromHash($note->hash),
                [] === $losses ? null : \sprintf('Formatting a change would lose: %s.', implode(', ', $losses)),
                '---',
                $note->text ?? 'Too long to be shown.',
            ], static fn (?string $part): bool => null !== $part));
        });
    }

    /**
     * @param string          $number               Ticket number as written, e.g. "O-8797" or "8797"
     * @param int             $message              Id of the note as listed by read_ticket
     * @param string          $version              Version of the note from read_note
     * @param string          $text                 The whole new text as Markdown, in German
     * @param bool            $acceptFormattingLoss Only after the user agreed to lose the formatting read_note names
     * @param TicketType|null $type                 Only needed if a helpdesk ticket and a project task share the number
     *
     * @return array{message: int}
     */
    #[McpTool(
        name: 'change_note',
        description: 'Replaces the text of an internal note. There is no previous version to restore. Change a note the user wrote only if they explicitly ask for it.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: true),
    )]
    public function changeNote(string $number, int $message, string $version, string $text, bool $acceptFormattingLoss = false, ?TicketType $type = null): array
    {
        return $this->runner->runWriting('change_note', $number, $type, function (User $user, TicketEntry $entry) use ($message, $version, $text, $acceptFormattingLoss): array {
            $this->notes->change($user, $entry->getTicket(), $message, $version, $text, $acceptFormattingLoss);

            return ['message' => $message];
        });
    }

    /**
     * @param string                                $number               Ticket number as written, e.g. "O-8797" or "8797"
     * @param TicketField                           $field                The customer sees title and description: change them only after the user agreed to the text in the chat
     * @param string                                $version              Version of this field from read_ticket
     * @param list<array{old: string, new: string}> $passages             What changes. "old" is copied exactly from read_ticket and occurs only once, everything else stays as it is
     * @param string|null                           $text                 The whole text instead of passages, only for the title or an empty description
     * @param bool                                  $acceptFormattingLoss Only after the user agreed to lose the formatting read_ticket names
     * @param TicketType|null                       $type                 Only needed if a helpdesk ticket and a project task share the number
     *
     * @return array{changed: bool, version: string|null, revision: int|null}
     */
    #[McpTool(
        name: 'change_ticket',
        description: 'Changes title, description or internal description of a released Odoo ticket. Follow the rules of get_writing_rules for "change". Returns the new version, or null if you have to read the ticket again for it, and the revision that restore_ticket can take back.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false),
    )]
    public function changeTicket(
        string $number,
        TicketField $field,
        string $version,
        #[Schema(items: ['type' => 'object', 'properties' => ['old' => ['type' => 'string', 'minLength' => 1], 'new' => ['type' => 'string']], 'required' => ['old', 'new'], 'additionalProperties' => false])]
        array $passages = [],
        ?string $text = null,
        bool $acceptFormattingLoss = false,
        ?TicketType $type = null,
    ): array {
        return $this->runner->runWriting('change_ticket', $number, $type, function (User $user, TicketEntry $entry, McpCall $call) use ($field, $version, $passages, $text, $acceptFormattingLoss): array {
            $call->setDetails([$field->value]);
            $parts = array_map(static fn (array $passage): TicketPassage => new TicketPassage($passage['old'], $passage['new']), $passages);
            $revision = $this->changes->change($user, $entry->getTicket(), $field, $version, $parts, $text, $acceptFormattingLoss);
            $hash = $revision?->getWrittenHash($field);

            return [
                'changed' => $revision instanceof TicketRevision,
                'version' => $revision instanceof TicketRevision ? (null === $hash ? null : TextVersion::fromHash($hash)) : $version,
                'revision' => $revision?->getId(),
            ];
        });
    }

    /**
     * @param string          $number   Ticket number as written, e.g. "O-8797" or "8797"
     * @param int             $revision Id of the revision from change_ticket or read_ticket
     * @param TicketType|null $type     Only needed if a helpdesk ticket and a project task share the number
     *
     * @return array{changed: bool, revision: int|null}
     */
    #[McpTool(
        name: 'restore_ticket',
        description: 'Writes the texts of an Odoo ticket from before a revision back, only if the user asks for it. Works for a day and as long as nobody changed the texts since. Returns a revision of its own, which can be taken back, too.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: true),
    )]
    public function restoreTicket(string $number, int $revision, ?TicketType $type = null): array
    {
        return $this->runner->runWriting('restore_ticket', $number, $type, function (User $user, TicketEntry $entry, McpCall $call) use ($revision): array {
            $restoration = $this->changes->restore($user, $entry->getTicket(), $revision);
            $call->setDetails(array_map(static fn (TicketField $field): string => $field->value, $restoration?->getFields() ?? []));

            return ['changed' => $restoration instanceof TicketRevision, 'revision' => $restoration?->getId()];
        });
    }

    /**
     * @param string          $parent              Number of the released main task, e.g. "O-8797" or "8797"
     * @param string          $title               Short and unique among the subtasks, in German
     * @param string          $description         Markdown, visible to the customer
     * @param string          $internalDescription Markdown, only for the team
     * @param TicketType|null $type                Only needed if a helpdesk ticket shares the number: a helpdesk ticket has no subtasks
     *
     * @return array{number: string, url: string, warnings: list<string>}
     */
    #[McpTool(
        name: 'create_subtask',
        description: 'Creates a subtask of a released Odoo project task and releases it for you. Follow the rules of get_writing_rules for "subtask". The same title is not created twice, so repeat the call unchanged if it failed.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function createSubtask(string $parent, string $title, string $description = '', string $internalDescription = '', ?TicketType $type = null): array
    {
        return $this->runner->runWriting('create_subtask', $parent, $type, function (User $user, TicketEntry $entry, McpCall $call) use ($title, $description, $internalDescription): array {
            $created = $this->subtasks->create($entry, $title, $description, $internalDescription);
            // The number of a task is its id.
            $call->setDetails([(string) $created->id]);

            return [
                'number' => (string) $created->id,
                'url' => $this->configuration->getRecordUrl($created->type->getModel(), $created->id),
                'warnings' => array_map(static fn (TicketCreationWarning $warning): string => match ($warning) {
                    TicketCreationWarning::SaleLineMissing => 'The sale order line could not be set. Tell the user.',
                    TicketCreationWarning::NotInProjectViews => 'The subtask does not show in the views of the project. Tell the user.',
                }, $created->warnings),
            ];
        });
    }
}
