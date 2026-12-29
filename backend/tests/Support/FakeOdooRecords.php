<?php

declare(strict_types=1);

namespace App\Tests\Support;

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
            ['id' => 40, 'name' => 'Shop Relaunch', 'partner_id' => [90, 'Kiwi GmbH'], 'partner_id.name' => 'Kiwi GmbH', 'active' => true],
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
        'mail.message.subtype' => [
            ['id' => 1, 'internal' => false],
            ['id' => 2, 'internal' => true],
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
            'in' => [] !== array_intersect((array) $value, $expected),
            'not in' => [] === array_intersect((array) $value, $expected),
            'ilike' => false !== mb_stripos((string) $value, (string) $expected),
            default => throw new \LogicException(\sprintf('The fake Odoo does not know the operator "%s".', $operator)),
        };
    }
}
