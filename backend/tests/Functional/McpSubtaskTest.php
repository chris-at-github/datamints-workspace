<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class McpSubtaskTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';
    private const string CREATE_CALL = '/json/2/project.task/create';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2027-01-01 12:00:00');
        $this->signIn('anna');
        $this->token = $this->createToken();
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
    }

    public function testCreatesAReleasedSubtask(): void
    {
        $answer = $this->create('Popup stays open', ['description' => 'Press **ESC**', 'internalDescription' => 'See `popup.ts`'])['structuredContent'];

        $task = array_slice($this->odoo->records->models['project.task'], -1)[0];
        self::assertSame((string) $task['id'], $answer['number']);
        self::assertStringEndsWith('/project.task/'.$task['id'], $answer['url']);
        self::assertSame([], $answer['warnings']);
        self::assertSame([7001, 'Build the checkout'], $task['parent_id']);
        self::assertSame('Popup stays open', $task['name']);
        self::assertSame('<p>Press <strong>ESC</strong></p>', $task['description']);
        self::assertSame('<p>See <code>popup.ts</code></p>', $task['internal_description']);
        $call = $this->get(self::TASK.'/mcp-calls')[0];
        self::assertSame(['create_subtask', 'ok', [$answer['number']]], [$call['tool'], $call['result'], $call['details']]);
        // Released at once, and nothing is left in the list of drafts.
        self::assertStringContainsString('Popup stays open', $this->callTool($this->token, 'read_ticket', ['number' => $answer['number']])['content'][0]['text']);
        self::assertSame([], $this->get('/api/tickets')['drafts']);
    }

    public function testSameTitleIsTheSameSubtaskForAnHour(): void
    {
        $first = $this->create('Part')['structuredContent'];
        self::mockTime('2027-01-01 13:00:00');
        self::assertSame($first['number'], $this->create(' Part ')['structuredContent']['number']);
        self::assertSame(1, $this->countCreations());

        self::assertNotSame($first['number'], $this->create('Other part')['structuredContent']['number']);
        self::mockTime('2027-01-01 13:00:01');
        self::assertNotSame($first['number'], $this->create('Part')['structuredContent']['number']);
    }

    public function testUnclearSubtaskWaitsForTheUser(): void
    {
        $this->odoo->losesCreateAnswer = true;
        $this->assertToolError('The user has to say in the workspace', $this->create('Part'));
        $this->odoo->losesCreateAnswer = false;
        $draft = $this->get('/api/tickets')['drafts'][0];
        self::assertSame(['unclear', true], [$draft['state'], $draft['byAssistant']]);
        self::assertTrue($this->get('/api/ticket-drafts/'.$draft['id'])['byAssistant']);

        // Neither again nor under another title.
        self::mockTime('2027-01-01 15:00:00');
        $this->assertToolError('whether the subtask "Part" was created', $this->create('Part'));
        $this->assertToolError('whether the subtask "Part" was created', $this->create('First part'));

        $task = array_slice($this->odoo->records->models['project.task'], -1)[0];
        $this->send('PUT', '/api/ticket-drafts/'.$draft['id'].'/ticket', ['id' => $task['id']]);
        self::assertResponseIsSuccessful();
        self::assertSame((string) $task['id'], $this->create('Part')['structuredContent']['number']);
        self::assertSame(1, $this->countCreations());
    }

    public function testRefusedSubtaskLeavesNoDraft(): void
    {
        $this->odoo->errors[self::CREATE_CALL] = [422, '{"message":"A field is missing."}'];

        $this->assertToolError('A field is missing.', $this->create('Part'));

        self::assertSame([], $this->get('/api/tickets')['drafts']);
        self::assertSame('ticket_rejected', $this->get(self::TASK.'/mcp-calls')[0]['result']);
        $this->odoo->errors = [];
        self::assertArrayHasKey('structuredContent', $this->create('Part'));
    }

    public function testUnreadSubtaskIsNotCreatedAgain(): void
    {
        $this->odoo->onRequest = function (string $path): void {
            if ('/json/2/project.task/write' === $path) {
                $this->odoo->errors['/json/2/project.task/search_read'] = [500, '{}'];
            }
        };
        $this->assertToolError('does not create a second one', $this->create('Part'));
        $this->odoo->onRequest = null;
        $this->odoo->errors = [];

        self::assertArrayHasKey('structuredContent', $this->create('Part'));
        self::assertSame(1, $this->countCreations());
    }

    public function testFailedLaterStepsAreWarnings(): void
    {
        $this->odoo->errors['/json/2/project.task/write'] = [500, '{}'];

        $answer = $this->create('Part')['structuredContent'];

        self::assertContains('The subtask does not show in the views of the project. Tell the user.', $answer['warnings']);
    }

    public function testOnlyMainTasksHaveSubtasks(): void
    {
        $this->send('PUT', '/api/tickets/project/7010/entry', ['released' => true]);
        $this->assertToolError('A subtask cannot have subtasks.', $this->callTool($this->token, 'create_subtask', ['parent' => '7010', 'title' => 'Part']));

        $this->send('PUT', '/api/tickets/helpdesk/100/entry', ['released' => true]);
        $this->assertToolError('A helpdesk ticket cannot have subtasks.', $this->callTool($this->token, 'create_subtask', ['parent' => '7001', 'title' => 'Part', 'type' => 'helpdesk']));
        self::assertSame(0, $this->countCreations());
    }

    public function testRefusesEmptyTitleAndTooLongTexts(): void
    {
        $this->assertToolError('The title is empty.', $this->create(' '));
        $this->assertToolError('too long', $this->create('Part', ['description' => str_repeat('a', 200_001)]));
        self::assertSame([], $this->get('/api/tickets')['drafts']);
    }

    /**
     * @param array<string, string> $texts
     *
     * @return array<mixed>
     */
    private function create(string $title, array $texts = []): array
    {
        return $this->callTool($this->token, 'create_subtask', ['parent' => 'O-7001', 'title' => $title, ...$texts]);
    }

    private function countCreations(): int
    {
        return \count(array_keys($this->odoo->requestedPaths, self::CREATE_CALL, true));
    }
}
