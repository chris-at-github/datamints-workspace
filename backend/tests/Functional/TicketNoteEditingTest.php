<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class TicketNoteEditingTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';
    private const string WRITE_CALL = '/json/2/mail.message/write';
    private const string EDITED = '<span class="o-mail-Message-edited"></span>';

    private int $noteId;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-30 12:00:00');
        $this->signIn('anna');
        $this->send('PUT', self::TASK.'/entry');
        $this->send('POST', self::TASK.'/notes', ['text' => 'Checked the **log**']);
        $this->send('POST', '/api/ticket-notes/'.$this->json()['id'].'/posting');
        $this->noteId = $this->get(self::TASK.'/conversation')['messages'][0]['id'];
    }

    public function testChangesOnlyTheTextAndMarksTheNote(): void
    {
        self::mockTime('2026-12-30 13:00:00');
        self::assertSame(['text' => 'Checked the **log**', 'losses' => []], array_diff_key($this->getText(), ['hash' => '']));

        $this->change(' Checked twice ');

        self::assertResponseStatusCodeSame(204);
        self::assertSame([['mail.message', [$this->noteId], ['body' => '<p>Checked twice</p>'.self::EDITED]]], $this->odoo->records->writes);
        // The mark is no part of the text and no formatting.
        self::assertSame(['text' => 'Checked twice', 'losses' => []], array_diff_key($this->getText(), ['hash' => '']));
        self::assertStringStartsWith('2026-12-30T13:00:00', $this->get('/api/tickets')['tickets'][0]['lastActivityAt']);
    }

    public function testUnchangedTextIsNotWritten(): void
    {
        $this->change('Checked the **log**');

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->odoo->records->writes);
    }

    public function testChangeInOdooIsOnlyOverwrittenOnceItWasSeen(): void
    {
        $seen = $this->getText()['hash'];
        $this->setInOdoo(['body' => '<p>Changed in Odoo</p>']);

        $this->change('Mine', $seen);
        $this->assertProblem(409, 'note_changed');
        self::assertSame([], $this->odoo->records->writes);

        $this->change('Mine');
        self::assertResponseStatusCodeSame(204);
    }

    public function testLosingFormattingNeedsAConfirmation(): void
    {
        $this->setInOdoo(['body' => '<p><u>Important</u></p>']);
        self::assertSame(['underline'], $this->getText()['losses']);

        $this->change('Changed');
        $this->assertProblem(409, 'formatting_loss');

        $this->change('Changed', accept: true);
        self::assertResponseStatusCodeSame(204);
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('provideOtherMessages')]
    public function testOtherMessagesCannotBeChanged(array $values): void
    {
        $this->setInOdoo($values);

        $this->assertNotEditable($this->noteId);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideOtherMessages(): iterable
    {
        yield 'of a colleague' => [['create_uid' => [12, 'Ben Example']]];
        yield 'visible to the customer' => [['subtype_id' => [1, 'Discussions']]];
        yield 'email' => [['message_type' => 'email']];
        yield 'with recipients' => [['partner_ids' => [70]]];
        yield 'with a mention' => [['body' => '<p><a href="#" class="o_mail_redirect" data-oe-id="70" data-oe-model="res.partner">@Kim</a></p>']];
        yield 'with an image' => [['body' => '<p>See <img src="/web/image/1"></p>']];
        yield 'deleted' => [['body' => '']];
    }

    public function testNoteWrittenInOdooCanBeChanged(): void
    {
        $this->odoo->records->models['mail.message'][] = [...$this->odoo->records->models['mail.message'][4], 'id' => 900, 'message_id' => '<other@odoo.test>'];

        $this->send('PATCH', self::TASK.'/messages/900/text', ['text' => 'Changed', 'hash' => $this->get(self::TASK.'/messages/900/text')['hash']]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['mail.message', [900]], \array_slice($this->odoo->records->writes[0], 0, 2));
    }

    public function testMessageOfAnotherTicketIsUnknown(): void
    {
        $this->send('GET', '/api/tickets/project/7010/messages/'.$this->noteId.'/text');

        $this->assertProblem(409, 'note_not_editable');
    }

    public function testConversationNamesTheOwnNotes(): void
    {
        self::assertSame([true, false, false], array_column($this->get(self::TASK.'/conversation')['messages'], 'editable'));

        $this->signIn('ben');
        self::assertSame([false, false, false], array_column($this->get(self::TASK.'/conversation')['messages'], 'editable'));
    }

    public function testRefusalOfOdoo(): void
    {
        $this->odoo->errors[self::WRITE_CALL] = [403, '{"message":"You may not change this message."}'];

        $this->change('Changed');

        $this->assertProblem(422, 'change_rejected');
        self::assertSame('You may not change this message.', $this->json()['detail']);
    }

    public function testLostAnswerIsCheckedInOdoo(): void
    {
        $this->odoo->losesWriteAnswer = true;
        $this->change('Changed');
        self::assertResponseStatusCodeSame(204);

        $this->odoo->errors[self::WRITE_CALL] = [504, 'Gateway Timeout'];
        $this->change('Changed again');
        $this->assertProblem(502, 'change_unclear');
    }

    public function testOnlyActiveTicketsAndTexts(): void
    {
        $this->change(' ');
        self::assertResponseStatusCodeSame(422);

        $this->send('PATCH', self::TASK.'/entry', ['archived' => true]);
        $this->change('Changed');
        $this->assertProblem(409, 'ticket_archived');

        $this->send('DELETE', self::TASK.'/entry');
        $this->change('Changed');
        $this->assertProblem(404, 'ticket_not_in_list');
        self::assertSame([], $this->odoo->records->writes);
    }

    private function assertNotEditable(int $messageId): void
    {
        $path = self::TASK.'/messages/'.$messageId.'/text';
        $this->send('GET', $path);
        $this->assertProblem(409, 'note_not_editable');
        $this->send('PATCH', $path, ['text' => 'Changed', 'hash' => 'any']);
        $this->assertProblem(409, 'note_not_editable');
        self::assertSame([], $this->odoo->records->writes);
    }

    /**
     * @return array<mixed>
     */
    private function getText(): array
    {
        return $this->get(self::TASK.'/messages/'.$this->noteId.'/text');
    }

    /**
     * @param string|null $hash the version the user has seen, null for the current one
     */
    private function change(string $text, ?string $hash = null, bool $accept = false): void
    {
        $hash ??= $this->getText()['hash'];
        $this->send('PATCH', self::TASK.'/messages/'.$this->noteId.'/text', ['text' => $text, 'hash' => $hash, 'acceptFormattingLoss' => $accept]);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function setInOdoo(array $values): void
    {
        foreach ($this->odoo->records->models['mail.message'] as &$message) {
            if ($this->noteId === $message['id']) {
                $message = [...$message, ...$values];
            }
        }
    }
}
