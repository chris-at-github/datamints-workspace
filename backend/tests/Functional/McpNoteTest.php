<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class McpNoteTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';
    private const string NOTE_CALL = '/json/2/project.task/message_post';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2027-01-01 12:00:00');
        $this->signIn('anna');
        $this->token = $this->createToken();
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
    }

    public function testPostsAnInternalNote(): void
    {
        $answer = $this->post('Checked the **log**');

        $message = $this->get(self::TASK.'/conversation')['messages'][0];
        self::assertSame($message['id'], $answer['structuredContent']['message']);
        self::assertSame('<p>Checked the <strong>log</strong></p>', $message['html']);
        self::assertTrue($message['internal']);
        self::assertTrue($message['byAssistant']);
        self::assertSame(['post_note', 'ok', []], $this->getLastCall());
    }

    public function testColleaguesDoNotSeeWhoWroteIt(): void
    {
        $this->post('Checked');

        $this->signIn('ben');

        self::assertFalse($this->get(self::TASK.'/conversation')['messages'][0]['byAssistant']);
    }

    public function testSameTextIsTheSameNoteForAnHour(): void
    {
        // The answer got lost on the way to Claude.
        $first = $this->post('Checked');
        self::mockTime('2027-01-01 13:00:00');
        self::assertSame($first['structuredContent'], $this->post(' Checked ')['structuredContent']);
        self::assertSame(1, $this->countPosts());

        self::mockTime('2027-01-01 13:00:01');
        $this->post('Checked');
        self::assertSame(2, $this->countPosts());
    }

    public function testLostAnswerLeadsToNoSecondNote(): void
    {
        $this->odoo->losesNoteAnswer = true;
        $this->assertToolError('Send exactly the same text again', $this->post('Checked'));
        self::assertSame(['post_note', 'note_unclear', []], $this->getLastCall());
        self::assertSame([['unclear', true]], array_map(static fn (array $note): array => [$note['state'], $note['byAssistant']], $this->get(self::TASK.'/notes')));
        $this->odoo->losesNoteAnswer = false;

        // Reworded it would be a duplicate.
        $this->assertToolError('the note that starts with "Checked" arrived', $this->post('Checked it'));

        self::mockTime('2027-01-01 14:30:00');
        self::assertArrayHasKey('structuredContent', $this->post('Checked'));
        self::assertSame(1, $this->countPosts());

        // The hour starts when the note is confirmed.
        self::mockTime('2027-01-01 15:00:00');
        $this->post('Checked');
        self::assertSame(1, $this->countPosts());
        $this->post('Checked it');
        self::assertSame(2, $this->countPosts());
    }

    public function testUnclearNoteThatNeverArrivedIsPosted(): void
    {
        $this->odoo->errors[self::NOTE_CALL] = [502, 'Bad gateway'];
        $this->assertToolError('Send exactly the same text again', $this->post('Checked'));
        $this->odoo->errors = [];
        self::mockTime('2027-01-01 12:02:00');

        self::assertArrayHasKey('structuredContent', $this->post('Checked'));
        self::assertCount(1, $this->findNotes('<p>Checked</p>'));
    }

    public function testSecondCallAtTheSameTimeIsRefused(): void
    {
        $this->odoo->losesNoteAnswer = true;
        $this->post('Checked');
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE ticket_note SET state = 'posting'");
        self::mockTime('2027-01-01 12:00:30');

        $this->assertToolError('Send exactly the same text again after a minute.', $this->post('Checked'));
        self::assertSame(1, $this->countPosts());
    }

    public function testRefusedNoteIsDiscarded(): void
    {
        $this->odoo->errors[self::NOTE_CALL] = [403, '{"message":"You may not write here."}'];

        $this->assertToolError('You may not write here.', $this->post('Checked'));

        self::assertSame([], $this->get(self::TASK.'/notes'));
        self::assertSame(['post_note', 'note_rejected', []], $this->getLastCall());
    }

    public function testWritesOnlyWhileTheTicketIsReleased(): void
    {
        $this->send('PATCH', self::TASK.'/entry', ['released' => false]);

        foreach ([
            ['post_note', ['text' => 'Checked']],
            ['read_note', ['message' => 501]],
            ['change_note', ['message' => 501, 'version' => 'x', 'text' => 'y']],
            ['change_ticket', ['field' => 'title', 'version' => 'x', 'text' => 'y']],
            ['restore_ticket', ['revision' => 1]],
        ] as [$tool, $arguments]) {
            $this->assertToolError('has not released ticket 7001', $this->callTool($this->token, $tool, ['number' => '7001', ...$arguments]));
        }

        $this->assertToolError('has not released ticket 7001', $this->callTool($this->token, 'create_subtask', ['parent' => '7001', 'title' => 'Part']));
        self::assertSame(0, $this->countPosts());
        self::assertSame([], $this->odoo->records->writes);
    }

    public function testReleaseOfAnotherUserDoesNotCount(): void
    {
        $this->signIn('ben');

        $this->assertToolError('has not released ticket 7001', $this->callTool($this->createToken(), 'post_note', ['number' => '7001', 'text' => 'Checked']));
    }

    public function testRefusesEmptyAndTooLongTexts(): void
    {
        $this->assertToolError('The note is empty.', $this->post(" \n"));
        $this->assertToolError('The note is too long.', $this->post(str_repeat('a', 200_001)));
        self::assertSame(0, $this->countPosts());
    }

    public function testFilesOfTheTicketKeepTheirToken(): void
    {
        $this->odoo->records->models['project.task'][0]['description'] = '<p><img src="/web/image/9?access_token=fake-1" alt="Screen"></p>';
        $this->odoo->records->models['mail.message'][0]['body'] = '<p><a href="https://odoo.test/web/content/8?access_token=fake-2">Log</a></p>';
        $text = $this->callTool($this->token, 'read_ticket', ['number' => '7001'])['content'][0]['text'];
        self::assertStringContainsString('![Screen](/web/image/9)', $text);
        self::assertStringContainsString('[Log](https://odoo.test/web/content/8)', $text);

        self::assertArrayHasKey('structuredContent', $this->post('![Screen](/web/image/9) [Log](https://odoo.test/web/content/8)'));

        $note = array_slice($this->odoo->records->models['mail.message'], -1)[0];
        self::assertStringContainsString('src="/web/image/9?access_token=fake-1"', $note['body']);
        self::assertStringContainsString('href="https://odoo.test/web/content/8?access_token=fake-2"', $note['body']);
        $this->assertToolError('The link /web/image/10 cannot be used', $this->post('See ![Screen](/web/image/10)'));
    }

    public function testChangesOwnNote(): void
    {
        $id = $this->post('Checked')['structuredContent']['message'];
        $version = $this->readVersion($id);

        self::assertArrayHasKey('structuredContent', $this->change($id, $version, 'Checked twice'));

        self::assertStringStartsWith('<p>Checked twice</p>', $this->get(self::TASK.'/conversation')['messages'][0]['html']);
        self::assertSame(['change_note', 'ok', []], $this->getLastCall());
        $this->assertToolError('Read the note again', $this->change($id, $version, 'Checked three times'));
        self::assertStringContainsString('written by you, can be changed', $this->callTool($this->token, 'read_ticket', ['number' => '7001'])['content'][0]['text']);
    }

    public function testNoteOfAColleagueStaysAsItIs(): void
    {
        $this->assertToolError('Only internal notes of the user can be changed', $this->callTool($this->token, 'read_note', ['number' => '7001', 'message' => 501]));
        $this->assertToolError('Only internal notes of the user can be changed', $this->change(501, 'x', 'Changed'));
        self::assertSame([], $this->odoo->records->writes);
    }

    public function testNoteLosesFormattingOnlyAfterAgreement(): void
    {
        $id = $this->post('Checked')['structuredContent']['message'];
        $this->odoo->records->write('mail.message', [$id], ['body' => '<p><span style="color: red">Checked</span></p>']);
        $version = $this->readVersion($id);

        $this->assertToolError('set acceptFormattingLoss only if they agree', $this->change($id, $version, 'New'));
        self::assertArrayHasKey('structuredContent', $this->change($id, $version, 'New', ['acceptFormattingLoss' => true]));
    }

    /**
     * @return array<mixed>
     */
    private function post(string $text): array
    {
        return $this->callTool($this->token, 'post_note', ['number' => 'O-7001', 'text' => $text]);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<mixed>
     */
    private function change(int $id, string $version, string $text, array $arguments = []): array
    {
        return $this->callTool($this->token, 'change_note', ['number' => '7001', 'message' => $id, 'version' => $version, 'text' => $text, ...$arguments]);
    }

    private function readVersion(int $id): string
    {
        $text = $this->callTool($this->token, 'read_note', ['number' => '7001', 'message' => $id])['content'][0]['text'];
        self::assertSame(1, preg_match('/^Version: (\w+)$/m', $text, $matches));

        return $matches[1];
    }

    private function countPosts(): int
    {
        return \count(array_keys($this->odoo->requestedPaths, self::NOTE_CALL, true));
    }

    /**
     * @return array<mixed>
     */
    private function findNotes(string $html): array
    {
        return array_filter($this->odoo->records->models['mail.message'], static fn (array $message): bool => $message['body'] === $html);
    }

    /**
     * @return array{string, string, list<string>}
     */
    private function getLastCall(): array
    {
        $call = $this->get(self::TASK.'/mcp-calls')[0];

        return [$call['tool'], $call['result'], $call['details']];
    }
}
