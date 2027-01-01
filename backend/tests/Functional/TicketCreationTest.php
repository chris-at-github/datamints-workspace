<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class TicketCreationTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const array HELPDESK = ['type' => 'helpdesk', 'id' => 5];
    private const array PROJECT = ['type' => 'project', 'id' => 40];

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-29 12:00:00');
        $this->signIn('anna');
    }

    public function testCreatesHelpdeskTicketWithoutMail(): void
    {
        $id = $this->createDraft(['title' => 'Login fails', 'rawText' => "Kim: it's * broken"], [
            'target' => self::HELPDESK, 'description' => "## Goal\n\n- [ ] Fix it", 'internalDescription' => 'Costs **2 h**', 'includeRawText' => true,
        ]);

        self::assertSame(['type' => 'helpdesk', 'id' => 103, 'warnings' => []], $this->createTicket($id));

        $ticket = $this->getOdooRecord('helpdesk.ticket', 103);
        self::assertSame('Login fails', $ticket['name']);
        self::assertSame([3, 'Neu ohne Mail'], $ticket['stage_id']);
        self::assertSame([5, 'Support Alpha'], $ticket['team_id']);
        self::assertSame(90, $ticket['partner_id']);
        self::assertStringContainsString('<ul class="o_checklist">', $ticket['description']);
        self::assertStringEndsWith('<h2>Anforderung durch Kunden</h2><p>Kim: it&apos;s * broken</p>', $ticket['description']);
        self::assertSame('<p>Costs <strong>2 h</strong></p>', $ticket['internal_description']);
        // The sale order line comes from the project.
        self::assertSame([['helpdesk.ticket', [103], ['sale_line_id' => 300]]], $this->odoo->records->writes);

        $list = $this->get('/api/tickets');
        self::assertSame([], $list['drafts']);
        self::assertSame(['Login fails'], array_column($list['tickets'], 'title'));
        self::assertSame("Kim: it's * broken", $this->get('/api/tickets/helpdesk/103')['rawText']);
    }

    public function testRawTextOfTheTicketIsOnlyForItsAuthor(): void
    {
        $this->createTicket($this->createDraft(['title' => 'Login fails', 'rawText' => 'Secret'], ['target' => self::HELPDESK, 'description' => '']));
        self::assertStringNotContainsString('Secret', (string) $this->getOdooRecord('helpdesk.ticket', 103)['description']);

        $this->signIn('ben');

        self::assertNull($this->get('/api/tickets/helpdesk/103')['rawText']);
    }

    public function testCreatesTaskInTheDefaultStage(): void
    {
        $id = $this->createDraft(['title' => 'New shop'], ['target' => self::PROJECT]);

        self::assertSame(['type' => 'project', 'id' => 7012, 'warnings' => []], $this->createTicket($id));

        $task = $this->getOdooRecord('project.task', 7012);
        self::assertSame([10, 'In progress'], $task['stage_id']);
        self::assertSame([[4, 11]], $task['user_ids']);
    }

    #[DataProvider('provideDeadlines')]
    public function testCreatesSubtask(string|false $parentDeadline, string $expected): void
    {
        $this->odoo->records->models['project.task'][0]['date_deadline'] = $parentDeadline;
        $this->odoo->records->models['project.task'][0]['priority'] = '1';
        $id = $this->createSubtaskDraft();

        self::assertSame(['type' => 'project', 'id' => 7012, 'warnings' => []], $this->createTicket($id));

        $task = $this->getOdooRecord('project.task', 7012);
        self::assertSame([7001, 'Build the checkout'], $task['parent_id']);
        self::assertSame([11, 'Backlog'], $task['stage_id']);
        self::assertSame([], $task['user_ids']);
        self::assertSame('1', $task['priority']);
        self::assertSame($expected, $task['date_deadline']);
        self::assertContains(['project.task', [7012], ['display_in_project' => true]], $this->odoo->records->writes);
        self::assertSame(['Payment form', 'Part one'], array_column($this->get('/api/tickets/project/7001')['subtasks'], 'title'));
    }

    /**
     * @return iterable<string, array{string|false, string}>
     */
    public static function provideDeadlines(): iterable
    {
        yield 'ahead' => ['2027-02-01 10:00:00', '2027-02-01 10:00:00'];
        // The end of the day in Berlin.
        yield 'passed' => ['2026-12-01 10:00:00', '2027-01-05 22:59:59'];
        yield 'none' => [false, '2027-01-05 22:59:59'];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('provideIncompleteDrafts')]
    public function testIncompleteDraftStaysOpen(array $changes, string $code): void
    {
        $id = $this->createDraft(['title' => 'Something'], $changes);

        $this->sendToDraft('POST', $this->path($id), '/ticket');

        $this->assertProblem(422, $code);
        $this->assertNothingCreated($id);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideIncompleteDrafts(): iterable
    {
        yield 'no target' => [['title' => 'Something'], 'draft_without_target'];
        yield 'no title' => [['title' => ' ', 'target' => self::HELPDESK], 'draft_without_title'];
        yield 'team without the stage' => [['target' => ['type' => 'helpdesk', 'id' => 6]], 'stage_missing'];
    }

    public function testStageWithMailStopsBeforeCreating(): void
    {
        $this->odoo->records->models['helpdesk.stage'][1]['template_id'] = [20, 'Ticket received'];
        $this->odoo->records->models['project.task.type'][1]['mail_template_id'] = [21, 'Task received'];

        foreach ([self::HELPDESK, self::PROJECT] as $target) {
            $id = $this->createDraft(['title' => 'Something'], ['target' => $target]);
            $this->sendToDraft('POST', $this->path($id), '/ticket');

            $this->assertProblem(422, 'stage_sends_mail');
            $this->assertNothingCreated($id);
        }
    }

    public function testErrorOfOdooNamesTheReasonAndKeepsTheDraft(): void
    {
        $this->odoo->errors['/json/2/helpdesk.ticket/create'] = [403, '{"message":"You may not create tickets."}'];
        $id = $this->createDraft(['title' => 'Something'], ['target' => self::HELPDESK]);

        $this->sendToDraft('POST', $this->path($id), '/ticket');

        $this->assertProblem(422, 'ticket_rejected');
        self::assertSame('You may not create tickets.', $this->json()['detail']);
        $this->assertNothingCreated($id);
    }

    public function testSecondRequestCreatesNoSecondTicket(): void
    {
        $id = $this->createDraft(['title' => 'Something'], ['target' => self::HELPDESK]);
        $first = $this->createTicket($id);

        self::assertSame($first, $this->createTicket($id));
        self::assertSame(1, $this->countCreateCalls());
    }

    public function testRequestDuringTheCreationIsRefused(): void
    {
        $id = $this->createDraft(['title' => 'Something'], ['target' => self::HELPDESK]);
        $this->setState($id, 'creating', '2026-12-29 11:59:30');

        foreach ([['POST', '/ticket', ['version' => 2]], ['PATCH', '', ['version' => 2, 'title' => 'Changed']], ['DELETE', '', null]] as [$method, $path, $data]) {
            $this->send($method, $this->path($id).$path, $data);
            $this->assertProblem(409, 'draft_locked');
        }

        self::assertSame(0, $this->countCreateCalls());
    }

    public function testCreationThatNeverFinishedIsUnclearAfterAMinute(): void
    {
        $id = $this->createDraft(['title' => 'Something'], ['target' => self::HELPDESK]);
        $this->setState($id, 'creating', '2026-12-29 11:59:01');
        self::assertSame('creating', $this->get($this->path($id))['state']);

        self::mockTime('2026-12-29 12:00:01');

        self::assertSame('unclear', $this->get($this->path($id))['state']);
    }

    /**
     * The first attempt is still reading when the draft was opened and started again.
     */
    public function testOvertakenAttemptCreatesNothing(): void
    {
        $id = $this->createDraft(['title' => 'Something'], ['target' => self::HELPDESK]);
        $this->odoo->onRequest = function (string $path) use ($id): void {
            if ('/json/2/helpdesk.stage/search_read' === $path) {
                $this->setState($id, 'creating', '2026-12-29 12:01:30');
            }
        };

        $this->sendToDraft('POST', $this->path($id), '/ticket');

        $this->assertProblem(409, 'draft_locked');
        self::assertSame(0, $this->countCreateCalls());
        self::assertSame('creating', $this->get($this->path($id))['state']);
    }

    public function testTheMinuteStartsWithTheCreateCall(): void
    {
        $id = $this->createDraft(['title' => 'Something'], ['target' => self::HELPDESK]);
        $this->odoo->losesCreateAnswer = true;
        $this->odoo->onRequest = static function (string $path): void {
            if ('/json/2/helpdesk.stage/search_read' === $path) {
                self::mockTime('2026-12-29 12:00:50');
            }
        };

        $this->sendToDraft('POST', $this->path($id), '/ticket');

        self::assertStringStartsWith('2026-12-29T12:01:50', $this->get($this->path($id))['reopenableAt']);
    }

    /**
     * @param array{int, string}|null $error null for a timeout after Odoo created the ticket
     */
    #[DataProvider('provideLostAnswers')]
    public function testLostAnswerLocksTheDraft(?array $error): void
    {
        $id = $this->loseAnswer($error);

        $draft = $this->get($this->path($id));
        self::assertSame('unclear', $draft['state']);
        $this->sendToDraft('PATCH', $this->path($id), '', ['title' => 'Changed']);
        $this->assertProblem(409, 'draft_locked');
        $this->sendToDraft('POST', $this->path($id), '/ticket');
        $this->assertProblem(409, 'draft_locked');
        self::assertSame(1, $this->countCreateCalls());
    }

    /**
     * @return iterable<string, array{array{int, string}|null}>
     */
    public static function provideLostAnswers(): iterable
    {
        yield 'timeout' => [null];
        yield 'gateway error' => [[504, '<html>']];
        yield 'answer without id' => [[200, 'true']];
        yield 'answer without JSON' => [[200, '<html>']];
    }

    public function testLinksTheTicketOfAnUnclearDraft(): void
    {
        $this->createTicket($this->createDraft(['title' => 'Something'], ['target' => self::HELPDESK]));
        $id = $this->loseAnswer(null);

        // The ticket of the first draft has the same title.
        $matches = $this->get($this->path($id).'/matches');
        self::assertSame([['type' => 'helpdesk', 'id' => 104, 'number' => '9104', 'title' => 'Something', 'group' => 'Support Alpha']], $matches);

        $this->send('PUT', $this->path($id).'/ticket', ['id' => 100]);
        $this->assertProblem(422, 'ticket_does_not_match');

        $this->send('PUT', $this->path($id).'/ticket', ['id' => 104]);
        self::assertResponseIsSuccessful();
        self::assertSame(['type' => 'helpdesk', 'id' => 104, 'warnings' => []], $this->json());
        self::assertCount(2, $this->get('/api/tickets')['tickets']);
        self::assertSame([], $this->get('/api/tickets')['drafts']);
    }

    public function testUnclearDraftCanBeOpenedAfterAMinute(): void
    {
        $id = $this->loseAnswer([502, '<html>']);
        self::assertSame([], $this->get($this->path($id).'/matches'));

        self::mockTime('2026-12-29 12:00:59');
        $this->send('DELETE', $this->path($id).'/lock');
        $this->assertProblem(409, 'creation_may_be_running');

        self::mockTime('2026-12-29 12:01:00');
        $this->send('DELETE', $this->path($id).'/lock');
        self::assertResponseStatusCodeSame(204);
        self::assertSame('open', $this->get($this->path($id))['state']);

        $this->send('GET', $this->path($id).'/matches');
        $this->assertProblem(409, 'draft_not_unclear');
    }

    public function testFailedLaterStepsAreWarnings(): void
    {
        $this->odoo->errors['/json/2/project.task/write'] = [403, '{"message":"No"}'];

        self::assertSame(['not_in_project_views', 'sale_line_missing'], $this->createTicket($this->createSubtaskDraft())['warnings']);
        self::assertSame(['Build the checkout', 'Part one'], self::sorted(array_column($this->get('/api/tickets')['tickets'], 'title')));
    }

    public function testUnreadTicketIsNotCreatedAgain(): void
    {
        $id = $this->createDraft(['title' => 'Something'], ['target' => self::HELPDESK]);
        $this->odoo->errors['/json/2/helpdesk.ticket/search_read'] = [500, '{"message":"Broken"}'];

        $this->sendToDraft('POST', $this->path($id), '/ticket');

        $this->assertProblem(502, 'ticket_not_read');
        self::assertSame('created', $this->get('/api/tickets')['drafts'][0]['state']);

        $this->odoo->errors = [];
        self::assertSame(103, $this->createTicket($id)['id']);
        self::assertSame(1, $this->countCreateCalls());
        self::assertSame([], $this->get('/api/tickets')['drafts']);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $changes
     */
    private function createDraft(array $data, array $changes = []): int
    {
        $this->send('POST', '/api/ticket-drafts', $data);
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];
        $this->sendToDraft('PATCH', $this->path($id), '', $changes);
        self::assertResponseIsSuccessful();

        return $id;
    }

    private function createSubtaskDraft(): int
    {
        $this->send('PUT', '/api/tickets/project/7001/entry');

        return $this->createDraft(['title' => 'Part one', 'parentId' => 7001]);
    }

    /**
     * @return array<mixed>
     */
    private function createTicket(int $draftId): array
    {
        $this->sendToDraft('POST', $this->path($draftId), '/ticket');
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    /**
     * @param array{int, string}|null $error
     */
    private function loseAnswer(?array $error): int
    {
        $id = $this->createDraft(['title' => 'Something'], ['target' => self::HELPDESK]);
        $this->odoo->requestedPaths = [];
        $this->odoo->losesCreateAnswer = null === $error;

        if (null !== $error) {
            $this->odoo->errors['/json/2/helpdesk.ticket/create'] = $error;
        }

        $this->sendToDraft('POST', $this->path($id), '/ticket');
        $this->assertProblem(502, 'creation_unclear');
        $this->odoo->losesCreateAnswer = false;

        return $id;
    }

    private function path(int $draftId): string
    {
        return '/api/ticket-drafts/'.$draftId;
    }

    private function setState(int $draftId, string $state, string $startedAt): void
    {
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE ticket_draft SET state = ?, creation_started_at = ? WHERE id = ?', [$state, $startedAt, $draftId]);
    }

    private function countCreateCalls(): int
    {
        return \count(array_filter($this->odoo->requestedPaths, static fn (string $path): bool => str_ends_with($path, '/create')));
    }

    private function assertNothingCreated(int $draftId): void
    {
        self::assertSame('open', $this->get($this->path($draftId))['state']);
        self::assertSame([], $this->get('/api/tickets')['tickets']);
        self::assertSame([], $this->odoo->records->writes);
    }

    /**
     * @return array<string, mixed>
     */
    private function getOdooRecord(string $model, int $id): array
    {
        return array_column($this->odoo->records->models[$model], null, 'id')[$id];
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
