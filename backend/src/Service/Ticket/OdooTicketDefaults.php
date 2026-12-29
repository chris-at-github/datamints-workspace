<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Odoo\OdooReference;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\TicketGroup;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRequestException;
use App\Service\Odoo\OdooClient;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads what the form of Odoo fills in for a new ticket, and a stage that sends no mail to the customer.
 */
final readonly class OdooTicketDefaults
{
    private const int DEADLINE_DAYS = 7;

    public function __construct(
        private ClockInterface $clock,
        #[Autowire(env: 'ODOO_HELPDESK_STAGE')]
        private string $helpdeskStage,
    ) {
    }

    /**
     * @return array<array-key, mixed> all values of the new ticket besides its texts
     *
     * @throws ApiProblemException if the ticket cannot be created there
     * @throws OdooException
     */
    public function read(OdooClient $client, TicketDraft $draft): array
    {
        if ($draft->getParent() instanceof Ticket) {
            return $this->readForSubtask($client, $draft->getParent()->getOdooId());
        }

        $group = $draft->getTargetGroup();

        if (!$group instanceof TicketGroup) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'draft_without_target', 'The draft needs a team or a project.');
        }

        $values = $this->readForm($client, $group->getType(), $group->getOdooId());

        return [...$values, 'stage_id' => match ($group->getType()) {
            TicketType::Helpdesk => $this->findHelpdeskStage($client, $group->getOdooId()),
            TicketType::Project => $this->findTaskStage($client, $group->getOdooId(), \is_int($values['stage_id'] ?? null) ? $values['stage_id'] : null),
        }];
    }

    /**
     * A subtask gets no assignees, the priority of its parent and its deadline, if that lies ahead.
     *
     * @return array<array-key, mixed>
     */
    private function readForSubtask(OdooClient $client, int $parentId): array
    {
        $parent = $this->search($client, 'project.task', [
            'domain' => [['id', '=', $parentId]],
            'fields' => ['project_id', 'parent_id', 'priority', 'date_deadline'],
        ])[0] ?? throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'parent_not_found', 'Odoo has no such parent task, or you may not read it.');
        $project = $parent->getReference('project_id');

        if ($parent->getReference('parent_id') instanceof OdooReference) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'parent_is_subtask', 'A subtask cannot have subtasks.');
        }

        if (!$project instanceof OdooReference) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'parent_without_project', 'The parent task belongs to no project.');
        }

        $values = [
            ...$this->readForm($client, TicketType::Project, $project->id),
            'parent_id' => $parentId,
            'user_ids' => [],
            'stage_id' => $this->findTaskStage($client, $project->id, null),
            'date_deadline' => $this->getDeadline($client, $parent),
        ];

        if ('' !== $parent->getString('priority')) {
            $values['priority'] = $parent->getString('priority');
        }

        return $values;
    }

    /**
     * The same two calls the form makes: the defaults, then what follows from the team or project, e.g. the customer.
     *
     * @return array<array-key, mixed>
     */
    private function readForm(OdooClient $client, TicketType $type, int $groupId): array
    {
        $groupField = $type->getGroupField();
        $fields = match ($type) {
            TicketType::Helpdesk => ['team_id', 'project_id', 'partner_id', 'sale_line_id', 'user_id', 'company_id', 'priority'],
            TicketType::Project => ['project_id', 'partner_id', 'sale_line_id', 'user_ids', 'company_id', 'priority', 'stage_id'],
        };
        $context = ['default_'.$groupField => $groupId];
        $defaults = $client->call($type->getModel(), 'default_get', ['fields' => $fields, 'context' => $context]);

        if (!\is_array($defaults)) {
            throw new OdooRequestException('Odoo did not return the defaults of a new ticket.');
        }

        $values = [...$defaults, $groupField => $groupId];
        $answer = $client->call($type->getModel(), 'onchange', [
            'values' => $values,
            'field_names' => [$groupField],
            // Empty specifications ask for the ids of references only, they have to be JSON objects.
            'fields_spec' => array_map(static fn (): object => new \stdClass(), array_flip($fields)),
            'context' => $context,
        ]);

        if (!\is_array($answer) || !\is_array($answer['value'] ?? null)) {
            throw new OdooRequestException('Odoo did not return the values of a new ticket.');
        }

        return [...$values, ...$answer['value']];
    }

    /**
     * The default stage of a team sends the customer a mail, so there is no fallback to it.
     */
    private function findHelpdeskStage(OdooClient $client, int $teamId): int
    {
        $stage = $this->search($client, 'helpdesk.stage', [
            'domain' => [['team_ids', 'in', [$teamId]], ['name', '=', $this->helpdeskStage]],
            'fields' => ['name', 'template_id'],
            'limit' => 1,
        ])[0] ?? throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'stage_missing', \sprintf('The team has no stage "%s", which is needed to send the customer no mail.', $this->helpdeskStage));

        return $this->withoutMail($stage, 'template_id');
    }

    /**
     * @param int|null $stageId null for the first stage of the project
     */
    private function findTaskStage(OdooClient $client, int $projectId, ?int $stageId): int
    {
        $stage = $this->search($client, 'project.task.type', [
            'domain' => [null === $stageId ? ['project_ids', 'in', [$projectId]] : ['id', '=', $stageId]],
            'fields' => ['name', 'mail_template_id'],
            'order' => 'sequence asc, id asc',
            'limit' => 1,
        ])[0] ?? throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'stage_missing', 'The project has no stage for new tasks.');

        return $this->withoutMail($stage, 'mail_template_id');
    }

    private function withoutMail(OdooRecord $stage, string $templateField): int
    {
        if ($stage->getReference($templateField) instanceof OdooReference) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'stage_sends_mail', \sprintf('The stage "%s" would send a mail to the customer.', $stage->getString('name')));
        }

        return $stage->getId();
    }

    /**
     * The deadline of the parent, or the end of the day in a week for the user, in UTC as Odoo stores it.
     */
    private function getDeadline(OdooClient $client, OdooRecord $parent): string
    {
        $now = $this->clock->now();

        if ('' !== $parent->getString('date_deadline') && $parent->getDate('date_deadline') > $now) {
            return $parent->getString('date_deadline');
        }

        return $now
            ->setTimezone(new \DateTimeZone($client->getUser()->timeZone ?? 'UTC'))
            ->modify(\sprintf('+%d days', self::DEADLINE_DAYS))
            ->setTime(23, 59, 59)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<OdooRecord>
     */
    private function search(OdooClient $client, string $model, array $parameters): array
    {
        return OdooRecord::fromAnswer($client->call($model, 'search_read', $parameters));
    }
}
