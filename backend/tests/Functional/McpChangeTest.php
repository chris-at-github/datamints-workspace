<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class McpChangeTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';
    private const string WRITE_CALL = '/json/2/project.task/write';
    private const string DESCRIPTION = '<h3>Goal</h3><p>Pay by card.</p><p><img src="/web/image/9?access_token=fake" alt="Screen"></p><p>Pay by bill.</p>';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2027-01-01 12:00:00');
        $this->signIn('anna');
        $this->token = $this->createToken();
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
        $this->setField('description', self::DESCRIPTION);
    }

    public function testReplacesPassagesAndKeepsTheRest(): void
    {
        $answer = $this->change('description', ['passages' => [
            // In another order than in the text.
            ['old' => 'by bill', 'new' => 'by invoice'],
            ['old' => 'Pay by card.', 'new' => "Pay by card.\n\n- Visa"],
        ]])['structuredContent'];

        $html = $this->getField('description');
        self::assertStringContainsString('Goal</h3>', $html);
        self::assertStringContainsString('<li>Visa</li>', $html);
        self::assertStringContainsString('/web/image/9?access_token=fake', $html);
        self::assertStringContainsString('Pay by invoice.', $html);
        self::assertTrue($answer['changed']);
        self::assertSame(['change_ticket', 'ok', ['description']], $this->getLastCall());
        self::assertSame($this->readVersion('description'), $answer['version']);
        self::assertStringContainsString(\sprintf('Revision %d, 2027-01-01', $answer['revision']), $this->read());
    }

    public function testChangesTheTitle(): void
    {
        $this->change('title', ['text' => " New\ntitle "]);
        self::assertSame('New title', $this->getField('name'));

        $this->change('title', ['passages' => [['old' => 'New', 'new' => 'Better']]]);
        self::assertSame('Better title', $this->getField('name'));
        self::assertSame('Better title', $this->get('/api/tickets')['tickets'][0]['title']);
    }

    public function testWritesAnEmptyDescription(): void
    {
        $this->setField('internal_description', false);

        $this->change('internalDescription', ['text' => 'Only **us**']);

        self::assertSame('<p>Only <strong>us</strong></p>', $this->getField('internal_description'));
        self::assertSame(self::DESCRIPTION, $this->getField('description'));
    }

    public function testSameTextWritesNothing(): void
    {
        $answer = $this->change('title', ['text' => 'Build the checkout'])['structuredContent'];

        self::assertSame([false, $this->readVersion('title'), null], [$answer['changed'], $answer['version'], $answer['revision']]);
        self::assertSame([], $this->odoo->records->writes);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('provideRefusedChanges')]
    public function testRefusesUnclearChanges(string $field, array $arguments, string $error, string $code): void
    {
        $this->assertToolError($error, $this->change($field, $arguments));

        self::assertSame(['change_ticket', $code, [$field]], $this->getLastCall());
        self::assertSame([], $this->odoo->records->writes);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string, string}>
     */
    public static function provideRefusedChanges(): iterable
    {
        yield 'unknown passage' => ['description', ['passages' => [['old' => 'by cash', 'new' => 'x']]], 'does not contain "by cash"', 'passage_not_found'];
        yield 'passage found twice' => ['description', ['passages' => [['old' => 'Pay by', 'new' => 'x']]], 'more than once', 'passage_ambiguous'];
        yield 'overlapping passages' => ['description', ['passages' => [['old' => 'by card', 'new' => 'x'], ['old' => 'card.', 'new' => 'y']]], 'overlap', 'passages_overlap'];
        yield 'one good and one unknown passage' => ['description', ['passages' => [['old' => 'by card', 'new' => 'x'], ['old' => 'by cash', 'new' => 'y']]], 'does not contain', 'passage_not_found'];
        yield 'whole text' => ['description', ['text' => 'New'], 'Name the passages', 'text_not_empty'];
        yield 'neither passages nor text' => ['description', [], 'either passages or text', 'change_incomplete'];
        yield 'both' => ['title', ['text' => 'New', 'passages' => [['old' => 'Build', 'new' => 'x']]], 'either passages or text', 'change_incomplete'];
        yield 'empty title' => ['title', ['text' => ' '], 'The title is empty.', 'text_empty'];
        yield 'long title' => ['title', ['text' => str_repeat('a', 1_001)], 'too long', 'text_too_long'];
        yield 'long description' => ['description', ['passages' => [['old' => 'by card', 'new' => str_repeat('a', 200_001)]]], 'too long', 'text_too_long'];
        yield 'image without a known token' => ['description', ['passages' => [['old' => 'by card', 'new' => '![](/web/image/10)']]], '/web/image/10 cannot be used', 'link_not_restorable'];
        yield 'outdated version' => ['title', ['text' => 'New', 'version' => 'abcdefabcdef'], 'Read the ticket again', 'ticket_changed'];
    }

    public function testLosesFormattingOnlyAfterAgreement(): void
    {
        $this->setField('description', '<p><span style="color: red">Pay by card.</span></p>');
        $arguments = ['passages' => [['old' => 'card', 'new' => 'bill']]];

        $this->assertToolError('set acceptFormattingLoss only if they agree', $this->change('description', $arguments));
        self::assertArrayHasKey('structuredContent', $this->change('description', [...$arguments, 'acceptFormattingLoss' => true]));
        self::assertSame('<p>Pay by bill.</p>', $this->getField('description'));
    }

    public function testLostAnswerIsNoErrorIfTheChangeArrived(): void
    {
        $this->odoo->losesWriteAnswer = true;

        self::assertTrue($this->change('title', ['text' => 'New title'])['structuredContent']['changed']);
    }

    public function testCrashLeavesATrace(): void
    {
        $version = $this->readVersion('title');
        $this->odoo->onRequest = static fn (string $path): null => self::WRITE_CALL === $path ? throw new \RuntimeException('Crash') : null;

        $this->callMcp($this->token, 'initialize', self::INITIALIZATION);
        $session = $this->client->getResponse()->headers->get('Mcp-Session-Id');
        $this->requestMcp($this->token, 'tools/call', ['name' => 'change_ticket', 'arguments' => ['number' => '7001', 'field' => 'title', 'version' => $version, 'text' => 'New']], $session);

        self::assertStringNotContainsString('Crash', (string) $this->client->getResponse()->getContent());
        $this->odoo->onRequest = null;
        self::assertSame('started', $this->getLastCall()[1]);
    }

    public function testRestoresAChangeOfClaude(): void
    {
        $revision = $this->change('description', ['passages' => [['old' => 'by card', 'new' => 'by cash']]])['structuredContent']['revision'];

        $answer = $this->restore($revision)['structuredContent'];

        self::assertTrue($answer['changed']);
        self::assertSame(self::DESCRIPTION, $this->getField('description'));
        self::assertSame(['restore_ticket', 'ok', ['description']], $this->getLastCall());
        $this->restore($answer['revision']);
        self::assertStringContainsString('by cash', $this->getField('description'));
    }

    public function testRestoresAChangeOfTheUser(): void
    {
        $texts = $this->get(self::TASK.'/texts');
        $this->send('PATCH', self::TASK.'/texts', ['title' => ['text' => 'New title', 'hash' => $texts['title']['hash']]]);
        self::assertResponseIsSuccessful();

        $this->restore($this->get(self::TASK.'/revisions')[0]['id']);

        self::assertSame('Build the checkout', $this->getField('name'));
    }

    public function testLaterChangeIsNotOverwritten(): void
    {
        $revision = $this->change('title', ['text' => 'New title'])['structuredContent']['revision'];
        $this->setField('name', 'Title of Ben');

        $this->assertToolError('Older texts can then only be restored by the user', $this->restore($revision));
        self::assertSame('Title of Ben', $this->getField('name'));
    }

    public function testRestoresOnlyOwnRevisionsOfTheLastDay(): void
    {
        $revision = $this->change('title', ['text' => 'New title'])['structuredContent']['revision'];
        $this->signIn('ben');
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
        $this->assertToolError('no longer available', $this->callTool($this->createToken(), 'restore_ticket', ['number' => '7001', 'revision' => $revision]));

        self::mockTime('2027-01-02 12:00:01');
        $this->assertToolError('Texts are kept for a day.', $this->restore($revision));
    }

    public function testRulesAreCompleteForEveryTask(): void
    {
        foreach (['note' => 'Interne Notiz', 'change' => 'Beschreibungen', 'subtask' => 'Unteraufgabe'] as $kind => $heading) {
            $text = $this->callTool($this->token, 'get_writing_rules', ['kind' => $kind])['content'][0]['text'];

            self::assertStringContainsString($heading, $text);
            self::assertStringContainsString('## Grundregeln', $text);
        }
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<mixed>
     */
    private function change(string $field, array $arguments): array
    {
        return $this->callTool($this->token, 'change_ticket', ['number' => 'O-7001', 'field' => $field, 'version' => $this->readVersion($field), ...$arguments]);
    }

    /**
     * @return array<mixed>
     */
    private function restore(int $revision): array
    {
        return $this->callTool($this->token, 'restore_ticket', ['number' => '7001', 'revision' => $revision]);
    }

    private function read(): string
    {
        return $this->callTool($this->token, 'read_ticket', ['number' => '7001'])['content'][0]['text'];
    }

    private function readVersion(string $field): string
    {
        self::assertSame(1, preg_match('/^- Versions for change_ticket: .*\b'.$field.' (\w+)/m', $this->read(), $matches));

        return $matches[1];
    }

    private function getField(string $field): string
    {
        return $this->odoo->records->models['project.task'][0][$field];
    }

    private function setField(string $field, string|false $value): void
    {
        $this->odoo->records->models['project.task'][0][$field] = $value;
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
