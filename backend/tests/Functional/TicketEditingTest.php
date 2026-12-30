<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class TicketEditingTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';
    private const string WRITE_CALL = '/json/2/project.task/write';

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-30 12:00:00');
        $this->signIn('anna');
        $this->send('PUT', self::TASK.'/entry');
    }

    public function testReadsTheTextsAsMarkdown(): void
    {
        $this->setInOdoo('description', '<h2>Goal</h2><p style="color: red">A <b>shop</b></p>');

        $texts = $this->get(self::TASK.'/texts');

        self::assertSame(['Build the checkout', "## Goal\n\nA **shop**", 'Secret margin'], array_column($texts, 'text'));
        self::assertSame([[], ['color'], []], array_column($texts, 'losses'));
        self::assertCount(3, array_unique(array_column($texts, 'hash')));
    }

    public function testNamesATextThatIsTooLong(): void
    {
        $this->setInOdoo('description', '<p>'.str_repeat('a', 200_001).'</p>');

        self::assertNull($this->get(self::TASK.'/texts')['description']['text']);
    }

    /**
     * @param array<string, string> $expected
     */
    #[DataProvider('provideTickets')]
    public function testWritesOnlyChangedTexts(string $path, string $model, int $id, array $expected): void
    {
        $this->send('PUT', $path.'/entry');

        $this->change(['title' => ' New title ', 'description' => "First\n\n- [x] Done", 'internalDescription' => $this->get($path.'/texts')['internalDescription']['text']], $path);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([$model, [$id], $expected], $this->odoo->records->writes[0]);
        self::assertCount(1, $this->odoo->records->writes);
        self::assertSame(['New title', "First\n\n- [x] Done"], array_slice(array_column($this->get($path.'/texts'), 'text'), 0, 2));
    }

    /**
     * @return iterable<string, array{string, string, int, array<string, string>}>
     */
    public static function provideTickets(): iterable
    {
        $expected = ['name' => 'New title', 'description' => "<p>First</p>\n<ul class=\"o_checklist\"><li class=\"o_checked\">Done</li></ul>"];

        yield 'helpdesk ticket' => ['/api/tickets/helpdesk/100', 'helpdesk.ticket', 100, $expected];
        yield 'task' => [self::TASK, 'project.task', 7001, $expected];
        yield 'subtask' => ['/api/tickets/project/7010', 'project.task', 7010, $expected];
    }

    public function testUnchangedTextsAreNotWritten(): void
    {
        $this->change(['title' => 'Build the checkout', 'description' => 'Checkout']);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->odoo->records->writes);
        self::assertSame([], $this->get(self::TASK.'/revisions'));
    }

    public function testEmptyTextClearsTheField(): void
    {
        $this->change(['internalDescription' => ' ']);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['internal_description' => false], $this->odoo->records->writes[0][2]);
    }

    public function testChangeCountsAsActivityAndRenamesTheTicketInTheList(): void
    {
        self::mockTime('2026-12-30 13:00:00');
        $this->change(['title' => 'New title']);
        $this->odoo->reachable = false;

        $ticket = $this->get('/api/tickets')['tickets'][0];

        self::assertSame('New title', $ticket['title']);
        self::assertStringStartsWith('2026-12-30T13:00:00', $ticket['lastActivityAt']);
    }

    public function testChangeInOdooIsOnlyOverwrittenOnceItWasSeen(): void
    {
        $seen = $this->get(self::TASK.'/texts');
        $this->setInOdoo('description', '<p>From Ben</p>');
        $change = ['description' => 'Mine', 'title' => 'New title'];

        $this->change($change, texts: $seen);
        $this->assertProblem(409, 'ticket_changed');
        self::assertSame([], $this->odoo->records->writes);

        // Changed once more after the user has seen the version of Ben.
        $seen = $this->get(self::TASK.'/texts');
        self::assertSame('From Ben', $seen['description']['text']);
        $this->setInOdoo('description', '<p>From Ben again</p>');
        $this->change($change, texts: $seen);
        $this->assertProblem(409, 'ticket_changed');

        $this->change($change);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('From Ben again', $this->get(self::TASK.'/revisions')[0]['texts'][1]['text']);
    }

    public function testChangeOfAnotherFieldIsNoConflict(): void
    {
        $seen = $this->get(self::TASK.'/texts');
        $this->setInOdoo('internal_description', '<p>From Ben</p>');

        $this->change(['description' => 'Mine'], texts: $seen);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('From Ben', $this->get(self::TASK.'/texts')['internalDescription']['text']);
    }

    public function testLosingFormattingNeedsAConfirmation(): void
    {
        $this->setInOdoo('description', '<p><u>Important</u></p>');

        $this->change(['title' => 'New title']);
        self::assertResponseStatusCodeSame(204);

        $this->change(['description' => 'Changed']);
        $this->assertProblem(409, 'formatting_loss');

        $this->change(['description' => 'Changed'], accept: true);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('Changed', $this->get(self::TASK.'/texts')['description']['text']);
    }

    public function testRestoresTheTextsExactlyAndCanBeTakenBack(): void
    {
        $html = '<p style="color: red">Red <u>text</u></p>';
        $this->setInOdoo('description', $html);
        $this->change(['title' => 'New title', 'description' => 'Changed'], accept: true);
        $revision = $this->get(self::TASK.'/revisions')[0];
        self::assertSame(['title', 'description'], array_column($revision['texts'], 'field'));
        self::assertSame(['Build the checkout', 'Red text'], array_column($revision['texts'], 'text'));
        $texts = $this->get(self::TASK.'/texts');
        self::assertSame([$texts['title']['hash'], $texts['description']['hash']], array_column($revision['texts'], 'writtenHash'));

        $this->restore($revision['id']);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['name' => 'Build the checkout', 'description' => $html], $this->odoo->records->writes[1][2]);
        $revisions = $this->get(self::TASK.'/revisions');
        self::assertCount(2, $revisions);
        self::assertSame(['New title', 'Changed'], array_column($revisions[0]['texts'], 'text'));
    }

    public function testRestoringOnlyReplacesTheVersionTheUserHasSeen(): void
    {
        $this->change(['description' => 'Changed']);
        $id = $this->get(self::TASK.'/revisions')[0]['id'];
        $seen = $this->get(self::TASK.'/texts');
        $this->setInOdoo('description', '<p>From Ben</p>');

        $this->restore($id, $seen);
        $this->assertProblem(409, 'ticket_changed');

        $this->send('POST', self::TASK.'/revisions/'.$id.'/restoration', []);
        $this->assertProblem(409, 'ticket_changed');

        $this->restore($id);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('Checkout', $this->get(self::TASK.'/texts')['description']['text']);
    }

    public function testPreviousTextsAreKeptForADay(): void
    {
        $this->change(['description' => 'Changed']);
        $id = $this->get(self::TASK.'/revisions')[0]['id'];

        self::mockTime('2026-12-31 11:59:59');
        self::assertCount(1, $this->get(self::TASK.'/revisions'));

        self::mockTime('2026-12-31 12:00:00');
        $this->restore($id);
        $this->assertProblem(404, 'revision_not_found');
        self::assertSame([], $this->get(self::TASK.'/revisions'));
    }

    public function testRevisionsBelongToTheirUser(): void
    {
        $this->change(['description' => 'Changed']);
        $id = $this->get(self::TASK.'/revisions')[0]['id'];
        $this->signIn('ben');
        $this->send('PUT', self::TASK.'/entry');

        self::assertSame([], $this->get(self::TASK.'/revisions'));
        $this->restore($id);
        $this->assertProblem(404, 'revision_not_found');
    }

    public function testRefusalOfOdooChangesNothing(): void
    {
        $this->odoo->errors[self::WRITE_CALL] = [403, '{"message":"You may not change this task."}'];

        $this->change(['description' => 'Changed']);

        $this->assertProblem(422, 'change_rejected');
        self::assertSame('You may not change this task.', $this->json()['detail']);
        self::assertSame([], $this->get(self::TASK.'/revisions'));
    }

    public function testLostAnswerIsCheckedInOdoo(): void
    {
        $this->odoo->losesWriteAnswer = true;

        $this->change(['description' => 'Changed']);

        self::assertResponseStatusCodeSame(204);
        self::assertNotNull($this->get(self::TASK.'/revisions')[0]['texts'][0]['writtenHash']);
    }

    public function testUnconfirmedChangeIsUnclearAndCanBeSentAgain(): void
    {
        $this->odoo->errors[self::WRITE_CALL] = [504, 'Gateway Timeout'];

        $this->change(['description' => 'Changed']);
        $this->assertProblem(502, 'change_unclear');
        // Odoo could still finish the change.
        self::assertNull($this->get(self::TASK.'/revisions')[0]['texts'][0]['writtenHash']);

        $this->odoo->errors = [];
        $this->change(['description' => 'Changed']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('Changed', $this->get(self::TASK.'/texts')['description']['text']);
    }

    public function testOnlyActiveTicketsOfTheListCanBeChanged(): void
    {
        $this->change(['title' => 'New title'], '/api/tickets/helpdesk/100');
        $this->assertProblem(404, 'ticket_not_in_list');

        $this->send('PATCH', self::TASK.'/entry', ['archived' => true]);
        $this->change(['title' => 'New title']);
        $this->assertProblem(409, 'ticket_archived');
        self::assertSame([], $this->odoo->records->writes);
    }

    public function testTicketOfOthersIsUnknown(): void
    {
        $this->send('GET', '/api/tickets/helpdesk/102/texts');

        $this->assertProblem(404, 'ticket_not_found');
    }

    #[DataProvider('provideInvalidTitles')]
    public function testTitleIsChecked(string $title): void
    {
        $this->change(['title' => $title]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->odoo->records->writes);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidTitles(): iterable
    {
        yield 'empty' => [' '];
        yield 'too long' => [str_repeat('a', 501)];
    }

    private function setInOdoo(string $field, string $value): void
    {
        foreach ($this->odoo->records->models['project.task'] as &$task) {
            if (7001 === $task['id']) {
                $task[$field] = $value;
            }
        }
    }

    /**
     * @param array<string, string> $changes
     * @param array<mixed>|null     $texts   the versions the user has seen, null for the current ones
     */
    private function change(array $changes, string $path = self::TASK, ?array $texts = null, bool $accept = false): void
    {
        $texts ??= $this->get($path.'/texts');
        $body = ['acceptFormattingLoss' => $accept];

        foreach ($changes as $field => $text) {
            $body[$field] = ['text' => $text, 'hash' => $texts[$field]['hash']];
        }

        $this->send('PATCH', $path.'/texts', $body);
    }

    /**
     * @param array<mixed>|null $texts the versions the user has seen, null for the current ones
     */
    private function restore(int $id, ?array $texts = null): void
    {
        $texts ??= $this->get(self::TASK.'/texts');
        $this->send('POST', self::TASK.'/revisions/'.$id.'/restoration', array_map(static fn (array $text): string => $text['hash'], $texts));
    }
}
