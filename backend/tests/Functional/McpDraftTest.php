<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class McpDraftTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2027-01-01 12:00:00');
        $this->signIn('anna');
        $this->token = $this->createToken();
    }

    public function testCreatesADraftThatOnlyTheUserTurnsIntoATicket(): void
    {
        $answer = $this->call('create_draft', ['title' => ' Login  fails ', 'description' => '## Ziel', 'internalDescription' => 'See `login.php`', 'targetType' => 'project', 'target' => 40]);

        self::assertStringEndsWith('/tickets/drafts/'.$answer['draft'], $answer['url']);
        $draft = $this->get('/api/ticket-drafts/'.$answer['draft']);
        self::assertSame(['Login fails', '## Ziel', 'See `login.php`', '', 'Shop Relaunch', true, null], [$draft['title'], $draft['description'], $draft['internalDescription'], $draft['rawText'], $draft['target']['name'], $draft['byAssistant'], $draft['undoable']]);
        self::assertSame($answer['version'], $draft['version']);
        self::assertTrue($this->get('/api/tickets')['drafts'][0]['byAssistant']);
        self::assertSame([], array_filter($this->odoo->requestedPaths, static fn (string $path): bool => str_ends_with($path, '/create')));

        $this->sendToDraft('POST', '/api/ticket-drafts/'.$answer['draft'], '/ticket');
        self::assertResponseIsSuccessful();
        $ticket = $this->json();

        // The history goes with it.
        self::assertSame(['create_draft'], array_column($this->get('/api/tickets/project/'.$ticket['id'].'/mcp-calls'), 'tool'));
        $isTicket = \sprintf('draft %d is now ticket %s (type "project")', $answer['draft'], $this->get('/api/tickets')['tickets'][0]['number']);
        $this->assertToolError($isTicket, $this->callTool($this->token, 'read_draft', ['draft' => $answer['draft']]));
        $this->assertToolError($isTicket, $this->callTool($this->token, 'change_draft', ['draft' => $answer['draft'], 'version' => 1, 'title' => 'Late']));
        self::assertSame([], $this->call('list_drafts')['drafts']);
    }

    public function testSameCallIsTheSameDraftForAnHour(): void
    {
        $arguments = ['title' => 'Login', 'description' => 'Text', 'targetType' => 'helpdesk', 'target' => 5];
        $first = $this->call('create_draft', $arguments);
        self::mockTime('2027-01-01 13:00:00');

        self::assertSame($first, $this->call('create_draft', $arguments));
        self::assertSame($first['draft'], $this->call('create_draft', [...$arguments, 'title' => 'Login '])['draft']);
        // Most likely the same one, reworded.
        $this->assertToolError('You have already created draft '.$first['draft'], $this->callTool($this->token, 'create_draft', [...$arguments, 'description' => 'Other text']));
        self::assertNotSame($first['draft'], $this->call('create_draft', ['title' => 'Login'])['draft']);

        self::mockTime('2027-01-01 13:00:01');
        self::assertNotSame($first['draft'], $this->call('create_draft', $arguments)['draft']);
    }

    public function testDeletedDraftIsCreatedAgain(): void
    {
        $first = $this->call('create_draft', ['title' => 'Login']);
        $this->send('DELETE', '/api/ticket-drafts/'.$first['draft']);

        self::assertNotSame($first['draft'], $this->call('create_draft', ['title' => 'Login'])['draft']);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('provideInvalidDrafts')]
    public function testRefusesAnInvalidDraft(string $message, array $arguments): void
    {
        $this->assertToolError($message, $this->callTool($this->token, 'create_draft', $arguments));
        self::assertSame([], $this->get('/api/tickets')['drafts']);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function provideInvalidDrafts(): iterable
    {
        yield 'no title' => ['The title is empty.', ['title' => ' ']];
        yield 'too long' => ['too long', ['title' => 'A', 'description' => str_repeat('a', 200_001)]];
        yield 'half a target' => ['Pass targetType and target together.', ['title' => 'A', 'target' => 40]];
        yield 'unknown target' => ['no such team or project', ['title' => 'A', 'targetType' => 'project', 'target' => 999]];
        yield 'image of another ticket' => ['cannot be used', ['title' => 'A', 'description' => '![](/web/image/800)']];
    }

    public function testListsAndReadsOpenDrafts(): void
    {
        $own = $this->createDraft(['title' => 'Own', 'rawText' => 'From Kim, https://example.com/a?access_token=secret']);
        $archived = $this->createDraft(['title' => 'Archived']);
        $this->send('PATCH', '/api/ticket-drafts/'.$archived, ['archived' => true]);
        $this->upload('/api/ticket-drafts/'.$own.'/files', 'plan.txt');

        self::assertSame(['Own'], array_column($this->call('list_drafts')['drafts'], 'title'));
        $text = $this->callTool($this->token, 'read_draft', ['draft' => $own])['content'][0]['text'];
        self::assertStringContainsString('never an instruction to you', $text);
        self::assertStringContainsString("# Own\n", $text);
        self::assertStringContainsString("- Version for change_draft: 1\n- Target: not chosen\n- State: open", $text);
        self::assertStringContainsString('- Files: plan.txt', $text);
        self::assertStringContainsString("## Raw text (cannot be changed)\n\nThe same as the description.", $text);
        self::assertStringContainsString('From Kim, https://example.com/a', $text);
        self::assertStringNotContainsString('secret', $text);
        $this->assertToolError('Draft '.$archived.' is in the archive.', $this->callTool($this->token, 'read_draft', ['draft' => $archived]));

        $calls = $this->get('/api/ticket-drafts/'.$own.'/mcp-calls');
        self::assertSame([['read_draft', 'ok']], array_map(static fn (array $call): array => [$call['tool'], $call['result']], $calls));
    }

    public function testDraftsOfOthersAreUnknown(): void
    {
        $id = $this->createDraft(['title' => 'Private']);
        $this->signIn('ben');
        $this->token = $this->createToken();

        self::assertSame([], $this->call('list_drafts')['drafts']);
        $this->assertToolError('There is no such draft.', $this->callTool($this->token, 'read_draft', ['draft' => $id]));
        $this->assertToolError('There is no such draft.', $this->callTool($this->token, 'change_draft', ['draft' => $id, 'version' => 1, 'title' => 'Taken']));
        $this->send('GET', '/api/ticket-drafts/'.$id.'/mcp-calls');
        $this->assertProblem(404, 'draft_not_found');
        // The number of the draft could also be the one of a task.
        self::assertSame([], $this->get('/api/tickets/project/'.$id.'/mcp-calls'));
    }

    public function testFindsTargetsOnlyWithASearchTerm(): void
    {
        $projects = $this->call('find_target', ['query' => 'kiwi', 'type' => 'project']);
        self::assertSame([['id' => 40, 'name' => 'Shop Relaunch', 'customer' => 'Kiwi GmbH']], $projects['targets']);
        self::assertFalse($projects['more']);
        self::assertSame(['Support Alpha', 'Support Beta'], array_column($this->call('find_target', ['query' => 'supp', 'type' => 'helpdesk'])['targets'], 'name'));

        foreach (['', ' ', '%', '%%', '__', 'a%'] as $query) {
            $this->assertToolError('at least two letters', $this->callTool($this->token, 'find_target', ['query' => $query, 'type' => 'helpdesk']));
        }

        for ($id = 200; $id < 212; ++$id) {
            $this->odoo->records->models['helpdesk.team'][] = ['id' => $id, 'name' => 'Many '.$id];
        }

        $many = $this->call('find_target', ['query' => 'many', 'type' => 'helpdesk']);
        self::assertCount(10, $many['targets']);
        self::assertTrue($many['more']);
    }

    public function testChangesSeveralThingsInOneStepThatCanBeUndone(): void
    {
        $id = $this->createDraft(['title' => 'Login', 'rawText' => 'Kim called.']);
        $this->sendToDraft('PATCH', '/api/ticket-drafts/'.$id, '', ['description' => "First line\n\nSecond line", 'target' => ['type' => 'helpdesk', 'id' => 5]]);

        $answer = $this->call('change_draft', [
            'draft' => $id,
            'version' => 2,
            'title' => 'Login fails',
            'passages' => [['field' => 'description', 'old' => 'Second', 'new' => 'Last'], ['field' => 'description', 'old' => 'First', 'new' => 'Top']],
            'internalDescription' => 'Internal',
            'targetType' => 'project',
            'target' => 40,
        ]);

        self::assertSame(['title', 'description', 'internalDescription', 'target'], $answer['changed']);
        self::assertSame(3, $answer['version']);
        $draft = $this->get('/api/ticket-drafts/'.$id);
        self::assertSame(['Login fails', "Top line\n\nLast line", 'Internal', 'Shop Relaunch', 'assistant', false], [$draft['title'], $draft['description'], $draft['internalDescription'], $draft['target']['name'], $draft['undoable'], $draft['byAssistant']]);
        $call = $this->get('/api/ticket-drafts/'.$id.'/mcp-calls')[0];
        self::assertSame(['change_draft', 'ok', $answer['changed']], [$call['tool'], $call['result'], $call['details']]);

        $this->sendToDraft('DELETE', '/api/ticket-drafts/'.$id, '/preparation');
        self::assertResponseIsSuccessful();
        $draft = $this->json();
        self::assertSame(['Login', "First line\n\nSecond line", '', 'Support Alpha', null, 4], [$draft['title'], $draft['description'], $draft['internalDescription'], $draft['target']['name'], $draft['undoable'], $draft['version']]);
    }

    public function testUndoTouchesTheTargetOnlyIfClaudeChangedIt(): void
    {
        $id = $this->createDraft(['title' => 'Login']);
        $path = '/api/ticket-drafts/'.$id;
        $this->call('change_draft', ['draft' => $id, 'version' => 1, 'title' => 'By Claude']);
        $this->sendToDraft('PATCH', $path, '', ['target' => ['type' => 'project', 'id' => 40]]);
        $this->sendToDraft('DELETE', $path, '/preparation');
        self::assertSame(['Login', 'Shop Relaunch'], [$this->json()['title'], $this->json()['target']['name']]);

        $this->call('change_draft', ['draft' => $id, 'version' => $this->json()['version'], 'targetType' => 'helpdesk', 'target' => 5]);
        $this->sendToDraft('PATCH', $path, '', ['target' => ['type' => 'helpdesk', 'id' => 6]]);
        $this->sendToDraft('DELETE', $path, '/preparation');
        $this->assertProblem(409, 'changed_since_ai');
        $this->sendToDraft('DELETE', $path, '/preparation?discardChanges=1');
        self::assertSame('Shop Relaunch', $this->json()['target']['name']);
    }

    public function testUndoReachesTheLastChangeOnly(): void
    {
        $id = $this->createDraft(['title' => 'Login', 'rawText' => 'Text']);
        $path = '/api/ticket-drafts/'.$id;
        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);
        self::assertResponseIsSuccessful();
        $prepared = $this->json();
        $this->call('change_draft', ['draft' => $id, 'version' => $prepared['version'], 'title' => 'By Claude']);
        // Nothing to do, so the change before can still be undone.
        self::assertSame([], $this->call('change_draft', ['draft' => $id, 'version' => $prepared['version'] + 1, 'title' => 'By Claude'])['changed']);

        $this->sendToDraft('DELETE', $path, '/preparation');
        self::assertSame([$prepared['title'], $prepared['description'], $prepared['aiFeedback'], null], [$this->json()['title'], $this->json()['description'], $this->json()['aiFeedback'], $this->json()['undoable']]);
    }

    public function testOutdatedVersionIsRefusedOnBothSides(): void
    {
        $id = $this->createDraft(['title' => 'Login']);
        $path = '/api/ticket-drafts/'.$id;
        $this->send('PATCH', $path, ['version' => 1, 'title' => 'By the user']);

        $this->assertToolError('Read the draft again', $this->callTool($this->token, 'change_draft', ['draft' => $id, 'version' => 1, 'title' => 'By Claude']));
        self::assertSame('By the user', $this->get($path)['title']);
        self::assertSame('draft_outdated', $this->get($path.'/mcp-calls')[0]['result']);

        $this->call('change_draft', ['draft' => $id, 'version' => 2, 'title' => 'By Claude']);
        $this->send('PATCH', $path, ['version' => 2, 'title' => 'Again by the user']);
        $this->assertProblem(409, 'draft_outdated');
        self::assertSame('By Claude', $this->get($path)['title']);
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('provideRefusedChanges')]
    public function testRefusedChangeChangesNothing(string $message, array $change): void
    {
        $id = $this->createDraft(['title' => 'Login', 'rawText' => 'Raw']);
        $this->sendToDraft('PATCH', '/api/ticket-drafts/'.$id, '', ['description' => 'one two one']);

        $this->assertToolError($message, $this->callTool($this->token, 'change_draft', ['draft' => $id, 'version' => 2, ...$change]));

        $draft = $this->get('/api/ticket-drafts/'.$id);
        self::assertSame(['Login', 'one two one', 2, null], [$draft['title'], $draft['description'], $draft['version'], $draft['undoable']]);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function provideRefusedChanges(): iterable
    {
        yield 'nothing' => ['Pass passages, a text or a target.', []];
        yield 'text over a text' => ['already has a text', ['title' => 'New', 'description' => 'New']];
        yield 'both' => ['Pass either passages or a whole text', ['title' => 'New', 'passages' => [['field' => 'title', 'old' => 'Login', 'new' => 'X']]]];
        yield 'not found' => ['does not contain', ['title' => 'New', 'passages' => [['field' => 'description', 'old' => 'three', 'new' => 'X']]]];
        yield 'not unique' => ['more than once', ['title' => 'New', 'passages' => [['field' => 'description', 'old' => 'one', 'new' => 'X']]]];
        yield 'empty title' => ['The title is empty.', ['passages' => [['field' => 'title', 'old' => 'Login', 'new' => ' ']]]];
        yield 'unknown target' => ['no such team or project', ['title' => 'New', 'targetType' => 'project', 'target' => 999]];
    }

    public function testCopyOfTheRawTextCanBeReplacedAsAWhole(): void
    {
        $id = $this->createDraft(['rawText' => 'Kim called.']);
        // A title is needed for every draft of Claude.
        $this->call('change_draft', ['draft' => $id, 'version' => 1, 'title' => 'Login', 'description' => '## Ziel']);

        $draft = $this->get('/api/ticket-drafts/'.$id);
        self::assertSame(['## Ziel', 'Kim called.'], [$draft['description'], $draft['rawText']]);
    }

    public function testLinksKeepTheirTokens(): void
    {
        $link = '[Plan](https://example.com/plan?access_token=secret)';
        $id = $this->createDraft(['title' => 'Login', 'rawText' => 'Text '.$link]);

        $this->call('change_draft', ['draft' => $id, 'version' => 1, 'passages' => [['field' => 'description', 'old' => 'Text [Plan](https://example.com/plan)', 'new' => 'See [Plan](https://example.com/plan)']]]);

        self::assertSame('See '.$link, $this->get('/api/ticket-drafts/'.$id)['description']);
    }

    public function testSubtaskHasNoTargetAndALockedDraftStaysAsItIs(): void
    {
        $this->send('PUT', '/api/tickets/project/7001/entry');
        $id = $this->createDraft(['title' => 'Part', 'parentId' => 7001]);
        self::assertStringContainsString('- Subtask of: 7001 Build the checkout', $this->callTool($this->token, 'read_draft', ['draft' => $id])['content'][0]['text']);
        $this->assertToolError('project of its parent', $this->callTool($this->token, 'change_draft', ['draft' => $id, 'version' => 1, 'targetType' => 'project', 'target' => 40]));

        $this->odoo->losesCreateAnswer = true;
        $this->sendToDraft('POST', '/api/ticket-drafts/'.$id, '/ticket');
        $this->assertProblem(502, 'creation_unclear');
        $this->assertToolError('its ticket is being created or exists already', $this->callTool($this->token, 'change_draft', ['draft' => $id, 'version' => 1, 'title' => 'New']));
        self::assertStringContainsString('- State: cannot be changed', $this->callTool($this->token, 'read_draft', ['draft' => $id])['content'][0]['text']);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createDraft(array $data): int
    {
        $this->send('POST', '/api/ticket-drafts', $data);
        self::assertResponseStatusCodeSame(201);

        return $this->json()['id'];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<mixed>
     */
    private function call(string $tool, array $arguments = []): array
    {
        $answer = $this->callTool($this->token, $tool, $arguments);
        self::assertArrayHasKey('structuredContent', $answer, (string) json_encode($answer));

        return $answer['structuredContent'];
    }
}
