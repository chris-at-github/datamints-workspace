<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Dto\Odoo\OdooGroup;
use App\Dto\Ticket\DraftPassage;
use App\Dto\Ticket\ListedDraft;
use App\Dto\Ticket\TicketDraftTarget;
use App\Dto\Ticket\TicketDraftTexts;
use App\Dto\Ticket\TicketPassage;
use App\Dto\Ticket\TicketReference;
use App\Entity\McpCall;
use App\Entity\TicketDraft;
use App\Entity\User;
use App\Enum\TicketField;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Service\Ticket\Claude\ClaudeDrafts;
use App\Service\Ticket\Markdown\DraftMarkdownWriter;
use App\Service\Ticket\TicketDrafts;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;

/**
 * The tools Claude Code prepares new tickets with. Only the user creates them in Odoo.
 */
final readonly class TicketDraftTools
{
    public function __construct(
        private McpToolRunner $runner,
        private ClaudeDrafts $claudeDrafts,
        private TicketDrafts $drafts,
        private DraftMarkdownWriter $markdownWriter,
        #[Autowire(env: 'FRONTEND_URL')]
        private string $frontendUrl,
    ) {
    }

    /**
     * @return array{drafts: list<array{draft: int, title: string, target: string, parent: string|null, lastActivity: string}>}
     */
    #[McpTool(name: 'list_drafts', description: 'Lists the open drafts of the user: tickets that do not exist in Odoo yet.', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function list(): array
    {
        return $this->runner->run(fn (User $user): array => ['drafts' => array_map(static fn (ListedDraft $draft): array => [
            'draft' => $draft->id,
            'title' => $draft->title,
            'target' => $draft->group,
            'parent' => $draft->parent instanceof TicketReference ? $draft->parent->number.' '.$draft->parent->title : null,
            'lastActivity' => $draft->lastActivityAt->format(\DATE_ATOM),
        ], $this->claudeDrafts->findOpen($user))]);
    }

    /**
     * @param int $draft Id of the draft from list_drafts, or the number at the end of its link
     */
    #[McpTool(name: 'read_draft', description: 'Reads an open draft of the user with its texts, and the version change_draft needs.', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function read(int $draft): string
    {
        return $this->runner->runWithDraft('read_draft', $draft, false, fn (User $user, TicketDraft $draft): string => $this->markdownWriter->write($this->drafts->getDetails($user, (int) $draft->getId()), $this->getUrl($draft)));
    }

    /**
     * @param string     $query At least two letters of the name; for a project also of the customer
     * @param TicketType $type  "helpdesk" finds teams, "project" finds projects
     *
     * @return array{targets: list<array{id: int, name: string, customer: string}>, more: bool}
     */
    #[McpTool(
        name: 'find_target',
        description: 'Finds the helpdesk team or project for a new Odoo ticket. Returns at most 10; "more" tells that a longer search term is needed.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function findTarget(string $query, TicketType $type): array
    {
        return $this->runner->run(function (User $user) use ($query, $type): array {
            $groups = $this->claudeDrafts->findTargets($user, $type, $query);

            return [
                'targets' => array_map(static fn (OdooGroup $group): array => ['id' => $group->odooId, 'name' => $group->name, 'customer' => $group->customer], \array_slice($groups, 0, ClaudeDrafts::MAX_TARGETS)),
                'more' => \count($groups) > ClaudeDrafts::MAX_TARGETS,
            ];
        });
    }

    /**
     * @param string          $title               Short, in German
     * @param string          $description         Markdown, in German, visible to the customer
     * @param string          $internalDescription Markdown, in German, only for the team
     * @param TicketType|null $targetType          Together with target
     * @param int|null        $target              Id from find_target, only if the user named or confirmed it
     *
     * @return array{draft: int, version: int, url: string}
     */
    #[McpTool(
        name: 'create_draft',
        description: 'Prepares a new Odoo ticket as a draft in the workspace. Only the user can create the ticket from it: give them the link. Follow the rules of get_writing_rules for "draft". The same call is not carried out twice, so repeat it unchanged if it failed.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function create(string $title, string $description = '', string $internalDescription = '', ?TicketType $targetType = null, ?int $target = null): array
    {
        return $this->runner->runLogged('create_draft', 'draft', function (User $user, McpCall $call) use ($title, $description, $internalDescription, $targetType, $target): array {
            $draft = $this->claudeDrafts->create($user, new TicketDraftTexts($title, $description, $internalDescription), $this->toTarget($targetType, $target));
            $call->setDraft($draft);

            return $this->describe($draft);
        });
    }

    /**
     * @param int                                                  $draft               Id of the draft
     * @param int                                                  $version             Version of the draft from read_draft
     * @param list<array{field: string, old: string, new: string}> $passages            What changes in a text. "old" is copied exactly from read_draft and occurs only once in its field
     * @param string|null                                          $title               The whole new title
     * @param string|null                                          $description         The whole text, only if the description is empty or the same as the raw text
     * @param string|null                                          $internalDescription The whole text, only if the internal description is empty
     * @param TicketType|null                                      $targetType          Together with target
     * @param int|null                                             $target              Id from find_target, only if the user named or confirmed it
     *
     * @return array{changed: list<string>, draft: int, version: int, url: string}
     */
    #[McpTool(
        name: 'change_draft',
        description: 'Changes an open draft, everything in one step: the user can only take back your last call. Change a draft of the user only if they ask for it.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false),
    )]
    public function change(
        int $draft,
        int $version,
        #[Schema(items: ['type' => 'object', 'properties' => ['field' => ['type' => 'string', 'enum' => ['title', 'description', 'internalDescription']], 'old' => ['type' => 'string', 'minLength' => 1], 'new' => ['type' => 'string']], 'required' => ['field', 'old', 'new'], 'additionalProperties' => false])]
        array $passages = [],
        ?string $title = null,
        ?string $description = null,
        ?string $internalDescription = null,
        ?TicketType $targetType = null,
        ?int $target = null,
    ): array {
        return $this->runner->runWithDraft('change_draft', $draft, true, function (User $user, TicketDraft $draft, McpCall $call) use ($version, $passages, $title, $description, $internalDescription, $targetType, $target): array {
            $changed = $this->claudeDrafts->change(
                $user,
                $draft,
                $version,
                array_map(static fn (array $passage): DraftPassage => new DraftPassage(TicketField::from($passage['field']), new TicketPassage($passage['old'], $passage['new'])), $passages),
                array_filter(['title' => $title, 'description' => $description, 'internalDescription' => $internalDescription], static fn (?string $text): bool => null !== $text),
                $this->toTarget($targetType, $target),
            );
            $call->setDetails($changed);

            return ['changed' => $changed, ...$this->describe($draft)];
        });
    }

    private function toTarget(?TicketType $type, ?int $id): ?TicketDraftTarget
    {
        if ((!$type instanceof TicketType) !== (null === $id)) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'change_incomplete', 'Pass targetType and target together.');
        }

        return $type instanceof TicketType && null !== $id ? new TicketDraftTarget($type, $id) : null;
    }

    /**
     * @return array{draft: int, version: int, url: string}
     */
    private function describe(TicketDraft $draft): array
    {
        return ['draft' => (int) $draft->getId(), 'version' => $draft->getVersion(), 'url' => $this->getUrl($draft)];
    }

    private function getUrl(TicketDraft $draft): string
    {
        return \sprintf('%s/tickets/drafts/%d', rtrim($this->frontendUrl, '/'), $draft->getId());
    }
}
