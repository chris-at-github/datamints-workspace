<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\Clock\Clock;

/**
 * Records of the fake Odoo and the part of its search the application uses.
 */
final class FakeOdooRecords
{
    private const int ANNA = 11;
    private const int BEN = 12;

    /**
     * "_readers" limits a record to these users, fields with a dot only exist for the search.
     *
     * @var array<string, list<array<string, mixed>>>
     */
    public array $models = [
        'helpdesk.team' => [
            ['id' => 5, 'name' => 'Support Alpha'],
            ['id' => 6, 'name' => 'Support Beta'],
        ],
        'project.project' => [
            ['id' => 40, 'name' => 'Shop Relaunch', 'partner_id' => [90, 'Kiwi GmbH'], 'partner_id.name' => 'Kiwi GmbH', 'active' => true, 'sale_line_id' => [300, 'Development']],
            ['id' => 41, 'name' => 'Old Shop', 'partner_id' => false, 'active' => false],
        ],
        'helpdesk.ticket' => [
            // The number differs from the record id on purpose.
            [
                'id' => 100, 'name' => 'Printer is offline', 'ticket_ref' => '7001', 'team_id' => [5, 'Support Alpha'], 'stage_id' => [1, 'New'], 'stage_id.fold' => false,
                'user_id' => self::ANNA, 'write_date' => '2026-12-20 08:00:00', 'active' => true,
                'description' => '<p>It <b>blinks</b>.</p><script>alert(1)</script>', 'internal_description' => false,
            ],
            [
                'id' => 101, 'name' => 'Closed request', 'ticket_ref' => '7002', 'team_id' => [5, 'Support Alpha'], 'stage_id' => [2, 'Solved'], 'stage_id.fold' => true,
                'user_id' => self::ANNA, 'write_date' => '2026-12-19 08:00:00', 'active' => false, 'description' => false, 'internal_description' => false,
            ],
            [
                'id' => 102, 'name' => 'Only for Ben', 'ticket_ref' => '7003', 'team_id' => [5, 'Support Alpha'], 'stage_id' => [1, 'New'], 'stage_id.fold' => false,
                'user_id' => self::BEN, 'write_date' => '2026-12-21 08:00:00', 'active' => true, 'description' => false, 'internal_description' => false, '_readers' => [self::BEN],
            ],
        ],
        'project.task' => [
            [
                'id' => 7001, 'name' => 'Build the checkout', 'project_id' => [40, 'Shop Relaunch'], 'stage_id' => [10, 'In progress'], 'state' => '01_in_progress',
                'user_ids' => [self::ANNA, self::BEN], 'parent_id' => false, 'write_date' => '2026-12-22 08:00:00', 'active' => true,
                'description' => '<p>Checkout</p>', 'internal_description' => '<p>Secret margin</p>',
            ],
            [
                'id' => 7010, 'name' => 'Payment form', 'project_id' => [40, 'Shop Relaunch'], 'stage_id' => [11, 'Backlog'], 'state' => '01_in_progress',
                'user_ids' => [self::BEN], 'parent_id' => [7001, 'Build the checkout'], 'write_date' => '2026-12-18 08:00:00', 'active' => true,
                'description' => false, 'internal_description' => false,
            ],
            [
                'id' => 7011, 'name' => 'Finished task', 'project_id' => [40, 'Shop Relaunch'], 'stage_id' => [12, 'Done'], 'state' => '1_done',
                'user_ids' => [self::ANNA], 'parent_id' => false, 'write_date' => '2026-12-23 08:00:00', 'active' => true,
                'description' => false, 'internal_description' => false,
            ],
        ],
        'helpdesk.stage' => [
            ['id' => 1, 'name' => 'New', 'team_ids' => [5, 6], 'sequence' => 1, 'template_id' => [20, 'Ticket received']],
            ['id' => 3, 'name' => 'Neu ohne Mail', 'team_ids' => [5], 'sequence' => 2, 'template_id' => false],
            ['id' => 4, 'name' => '🔵 In Bearbeitung', 'team_ids' => [5], 'sequence' => 3, 'template_id' => false],
            ['id' => 5, 'name' => 'Warten auf Kundeninfo', 'team_ids' => [5], 'sequence' => 4, 'template_id' => false],
            ['id' => 6, 'name' => 'Zur Abnahme', 'team_ids' => [5], 'sequence' => 5, 'template_id' => false],
            ['id' => 2, 'name' => 'Solved', 'team_ids' => [5], 'sequence' => 6, 'template_id' => false, 'fold' => true],
        ],
        'project.task.type' => [
            ['id' => 11, 'name' => 'Backlog', 'project_ids' => [40], 'sequence' => 1, 'mail_template_id' => false],
            ['id' => 10, 'name' => 'In progress', 'project_ids' => [40], 'sequence' => 2, 'mail_template_id' => false],
            ['id' => 13, 'name' => 'Review', 'project_ids' => [40], 'sequence' => 3, 'mail_template_id' => false],
            ['id' => 14, 'name' => 'Feedback', 'project_ids' => [40], 'sequence' => 4, 'mail_template_id' => false, 'rating_template_id' => [21, 'Rate us']],
            ['id' => 12, 'name' => 'Done', 'project_ids' => [40], 'sequence' => 5, 'mail_template_id' => false, 'fold' => true],
        ],
        'mail.message.subtype' => [
            ['id' => 1, 'internal' => false, 'default' => true],
            ['id' => 2, 'internal' => true, 'default' => false],
            ['id' => 30, 'internal' => false, 'default' => true, 'res_model' => 'project.task'],
        ],
        'res.partner' => [
            ['id' => 70, 'name' => 'Kim Customer', 'email' => 'kim@example.com'],
            ['id' => 71, 'name' => 'Ben Example', 'email' => 'ben@example.com'],
            ['id' => 72, 'name' => 'Anna Example', 'email' => 'anna@example.com'],
            ['id' => 73, 'name' => 'Accounting', 'email' => false],
        ],
        'res.users' => [
            ['id' => self::ANNA, 'partner_id' => [72, 'Anna Example'], 'share' => false, 'notification_type' => 'inbox'],
            ['id' => self::BEN, 'partner_id' => [71, 'Ben Example'], 'share' => false, 'notification_type' => 'inbox'],
            ['id' => 13, 'partner_id' => [70, 'Kim Customer'], 'share' => true, 'notification_type' => 'email'],
        ],
        // Accounting only follows the notes of the task.
        'mail.followers' => [
            ['id' => 1, 'res_model' => 'project.task', 'res_id' => 7001, 'partner_id' => [70, 'Kim Customer'], 'subtype_ids' => [1]],
            ['id' => 2, 'res_model' => 'project.task', 'res_id' => 7001, 'partner_id' => [71, 'Ben Example'], 'subtype_ids' => [1, 2]],
            ['id' => 3, 'res_model' => 'project.task', 'res_id' => 7001, 'partner_id' => [72, 'Anna Example'], 'subtype_ids' => [1]],
            ['id' => 4, 'res_model' => 'project.task', 'res_id' => 7001, 'partner_id' => [73, 'Accounting'], 'subtype_ids' => [2]],
            ['id' => 5, 'res_model' => 'helpdesk.ticket', 'res_id' => 100, 'partner_id' => [70, 'Kim Customer'], 'subtype_ids' => [1]],
            ['id' => 6, 'res_model' => 'helpdesk.ticket', 'res_id' => 100, 'partner_id' => [73, 'Accounting'], 'subtype_ids' => [1]],
            ['id' => 7, 'res_model' => 'project.task', 'res_id' => 7010, 'partner_id' => [72, 'Anna Example'], 'subtype_ids' => [1]],
        ],
        'mail.message' => [
            [
                'id' => 500, 'model' => 'project.task', 'res_id' => 7001, 'message_type' => 'comment', 'date' => '2026-12-22 09:00:00', 'author_id' => [70, 'Kim Customer'],
                'email_from' => 'kim@example.com', 'body' => '<p onclick="steal()">Any news?</p>', 'subtype_id' => [1, 'Discussions'], 'is_internal' => false, 'attachment_ids' => [800],
            ],
            [
                'id' => 501, 'model' => 'project.task', 'res_id' => 7001, 'message_type' => 'comment', 'date' => '2026-12-22 10:00:00', 'author_id' => [71, 'Ben Example'],
                'email_from' => false, 'body' => '<p>Waiting for the bank.</p>', 'subtype_id' => [2, 'Note'], 'is_internal' => false, 'attachment_ids' => [],
            ],
            [
                'id' => 502, 'model' => 'project.task', 'res_id' => 7001, 'message_type' => 'notification', 'date' => '2026-12-22 11:00:00', 'author_id' => false,
                'email_from' => false, 'body' => '<p>Stage changed</p>', 'subtype_id' => [1, 'Discussions'], 'is_internal' => false, 'attachment_ids' => [],
            ],
            [
                'id' => 503, 'model' => 'helpdesk.ticket', 'res_id' => 7001, 'message_type' => 'comment', 'date' => '2026-12-22 12:00:00', 'author_id' => false,
                'email_from' => 'other@example.com', 'body' => '<p>Another ticket</p>', 'subtype_id' => [1, 'Discussions'], 'is_internal' => false, 'attachment_ids' => [],
            ],
        ],
        'ir.attachment' => [
            ['id' => 800, 'res_model' => 'project.task', 'res_id' => 7001, 'name' => 'screenshot.png', 'mimetype' => 'image/png', 'file_size' => 2048],
        ],
    ];

    /** @var list<array{string, list<int>, array<string, mixed>}> model, ids and values */
    public array $writes = [];

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public function getDefaults(string $model, array $context): array
    {
        return 'project.task' === $model
            ? ['project_id' => $context['default_project_id'], 'user_ids' => [[4, self::ANNA]], 'priority' => '0', 'company_id' => 1]
            : ['team_id' => $context['default_team_id'], 'user_id' => self::ANNA, 'priority' => '0', 'company_id' => 1];
    }

    /**
     * What follows from the team or project. The sale order line stays empty, as in the real Odoo for helpdesk tickets.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    public function getFormValues(string $model, array $values): array
    {
        return 'project.task' === $model ? ['partner_id' => 90, 'stage_id' => 10] : ['project_id' => 40, 'partner_id' => 90];
    }

    /**
     * @param array<string, mixed> $values
     */
    public function create(string $model, array $values, int $userId): int
    {
        $id = max([0, ...array_column($this->models[$model], 'id')]) + 1;
        $now = Clock::get()->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');

        foreach (['project_id' => 'project.project', 'team_id' => 'helpdesk.team', 'stage_id' => 'helpdesk.ticket' === $model ? 'helpdesk.stage' : 'project.task.type', 'parent_id' => 'project.task'] as $field => $target) {
            if (\is_int($values[$field] ?? null)) {
                $values[$field] = [$values[$field], array_column($this->models[$target], 'name', 'id')[$values[$field]]];
            }
        }

        $this->models[$model][] = [...$values, 'id' => $id, 'ticket_ref' => (string) (9000 + $id), 'create_uid' => $userId, 'create_date' => $now, 'write_date' => $now, 'active' => true];

        return $id;
    }

    /**
     * @param array<string, mixed> $values
     */
    public function createAttachment(array $values, int $userId): int
    {
        $id = max([0, ...array_column($this->models['ir.attachment'], 'id')]) + 1;
        $content = (string) base64_decode((string) $values['datas'], true);
        $this->models['ir.attachment'][] = [...$values, 'id' => $id, 'file_size' => \strlen($content), 'create_uid' => $userId];

        return $id;
    }

    /**
     * Like Odoo it moves the attachments of the composer to the record and leaves others where they are.
     *
     * @param array<string, mixed>         $values
     * @param array{id: int, name: string} $user
     */
    public function postMessage(string $model, array $values, array $user): int
    {
        foreach ($this->models['ir.attachment'] as &$attachment) {
            if (\in_array($attachment['id'], $values['attachment_ids'], true) && 'mail.compose.message' === $attachment['res_model'] && $attachment['create_uid'] === $user['id']) {
                $attachment = [...$attachment, 'res_model' => $model, 'res_id' => $values['ids'][0]];
            }
        }

        unset($attachment);
        $id = max([0, ...array_column($this->models['mail.message'], 'id')]) + 1;
        $this->models['mail.message'][] = [
            'id' => $id, 'model' => $model, 'res_id' => $values['ids'][0], 'message_type' => $values['message_type'], 'date' => Clock::get()->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'author_id' => [$user['id'], $user['name']], 'email_from' => false, 'body' => true === ($values['body_is_html'] ?? false) ? $values['body'] : htmlspecialchars((string) $values['body']), 'is_internal' => false,
            'subtype_id' => 'mail.mt_note' === $values['subtype_xmlid'] ? [2, 'Note'] : [1, 'Discussions'], 'attachment_ids' => $values['attachment_ids'],
            'create_uid' => [$user['id'], $user['name']], 'partner_ids' => [], 'message_id' => $values['message_id'] ?? '<generated-'.$id.'@odoo.test>',
        ];

        return $id;
    }

    /**
     * @param list<int>            $ids
     * @param array<string, mixed> $values
     */
    public function write(string $model, array $ids, array $values): bool
    {
        $this->writes[] = [$model, $ids, $values];

        if (\is_int($values['stage_id'] ?? null)) {
            $stageId = $values['stage_id'];
            $values['stage_id'] = [$stageId, array_column($this->models['helpdesk.ticket' === $model ? 'helpdesk.stage' : 'project.task.type'], 'name', 'id')[$stageId]];
        }

        foreach ($this->models[$model] as &$record) {
            if (\in_array($record['id'], $ids, true)) {
                // Like the real Odoo it cleans the HTML it stores, here only the line breaks.
                $record = [...$record, ...array_map(static fn (mixed $value): mixed => \is_string($value) ? str_replace("\n", '', $value) : $value, $values)];
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $model, array $parameters, int $userId): array
    {
        $domain = $parameters['domain'];
        $records = array_filter($this->models[$model], fn (array $record): bool => $this->isReadable($record, $userId)
            && ($this->isActive($record) || $this->includesArchived($parameters, $domain))
            && $this->matches($record, $domain));

        if (isset($parameters['order'])) {
            [$field, $direction] = [...explode(' ', explode(',', (string) $parameters['order'])[0]), 'asc'];
            usort($records, static fn (array $first, array $second): int => ('desc' === $direction ? -1 : 1) * ($first[$field] <=> $second[$field]));
        }

        if (!isset($parameters['fields'])) {
            return array_values($records);
        }

        return array_map(
            static fn (array $record): array => ['id' => $record['id'], ...array_intersect_key($record, array_flip($parameters['fields']))],
            \array_slice($records, 0, $parameters['limit'] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $record
     */
    private function isReadable(array $record, int $userId): bool
    {
        return !isset($record['_readers']) || \in_array($userId, $record['_readers'], true);
    }

    /**
     * @param array<string, mixed> $record
     */
    private function isActive(array $record): bool
    {
        return $record['active'] ?? true;
    }

    /**
     * Odoo leaves out archived records unless the context or the domain asks for them.
     *
     * @param array<string, mixed> $parameters
     * @param list<mixed>          $domain
     */
    private function includesArchived(array $parameters, array $domain): bool
    {
        return false === ($parameters['context']['active_test'] ?? true) || \in_array('active', array_column($domain, 0), true);
    }

    /**
     * Conditions are joined with "and", "|" joins the next two with "or".
     *
     * @param array<string, mixed> $record
     * @param list<mixed>          $domain
     */
    private function matches(array $record, array $domain): bool
    {
        while ([] !== $domain) {
            $condition = array_shift($domain);
            $isMatch = '|' === $condition
                ? \count(array_filter(array_splice($domain, 0, 2), fn (array $part): bool => $this->fulfills($record, $part))) > 0
                : $this->fulfills($record, $condition);

            if (!$isMatch) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $record
     * @param array<mixed>         $condition
     */
    private function fulfills(array $record, array $condition): bool
    {
        [$field, $operator, $expected] = $condition;
        $value = $record[$field] ?? false;

        // A reference is compared by its id.
        if (\is_array($value) && \is_string($value[1] ?? null)) {
            $value = $value[0];
        }

        return match ($operator) {
            '=' => $value === $expected,
            '>=' => $value >= $expected,
            'in' => [] !== array_intersect((array) $value, $expected),
            'not in' => [] === array_intersect((array) $value, $expected),
            'ilike' => false !== mb_stripos((string) $value, (string) $expected),
            default => throw new \LogicException(\sprintf('The fake Odoo does not know the operator "%s".', $operator)),
        };
    }
}
