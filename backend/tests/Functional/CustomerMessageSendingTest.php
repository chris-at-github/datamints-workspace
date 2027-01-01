<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CustomerMessageSendingTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TICKET = '/api/tickets/helpdesk/100';
    private const string TASK = '/api/tickets/project/7001';
    private const string TICKET_CALL = '/json/2/helpdesk.ticket/message_post';
    private const string TASK_CALL = '/json/2/project.task/message_post';
    private const string WRITE_CALL = '/json/2/helpdesk.ticket/write';

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-30 12:00:00');
        $this->signIn('anna');
        $this->send('PUT', self::TICKET.'/entry');
        $this->send('PUT', self::TASK.'/entry');
    }

    public function testShowsEverythingBeforeSending(): void
    {
        $message = $this->create('Hallo **Kim**', ticket: self::TASK, attachmentIds: [800]);
        $this->upload($message.'/files');

        $sending = $this->get($message.'/sending');

        self::assertSame('<p>Hallo <strong>Kim</strong></p>', $sending['html']);
        // Without the sender and the follower of notes. Only a colleague can have the inbox.
        self::assertSame([
            ['id' => 71, 'name' => 'Ben Example', 'email' => 'ben@example.com', 'delivery' => 'inbox'],
            ['id' => 70, 'name' => 'Kim Customer', 'email' => 'kim@example.com', 'delivery' => 'email'],
        ], $sending['recipients']);
        self::assertSame([['screenshot.png', false]], array_map(static fn (array $attachment): array => [$attachment['name'], $attachment['internal']], $sending['attachments']));
        self::assertSame(['notes.txt'], array_column($sending['files'], 'name'));
        // Without a stage for the customer every open one, but none that sends a mail.
        self::assertSame(['Backlog', 'Review'], array_column($sending['stage']['options'], 'name'));
        self::assertSame(['id' => 10, 'name' => 'In progress'], $sending['stage']['current']);
        self::assertSame(0, $this->countCalls(self::TASK_CALL));
    }

    public function testSendsToTheCustomerWithFilesAndStage(): void
    {
        $message = $this->create('Hallo **Kim**', 'acceptance');
        $this->upload($message.'/files');
        $sending = $this->get($message.'/sending');
        self::assertSame(6, $sending['stage']['proposed']);

        $this->confirm($message, $sending, 6);

        self::assertResponseIsSuccessful();
        self::assertSame(['sent' => true, 'stageProblem' => null], $this->json());
        $sent = $this->get(self::TICKET.'/conversation')['messages'][0];
        self::assertSame([false, '<p>Hallo <strong>Kim</strong></p>', ['notes.txt']], [$sent['internal'], $sent['html'], $sent['attachments']]);
        self::assertSame(['helpdesk.ticket', [100], ['stage_id' => [6, 'Zur Abnahme'], 'completion_percentage' => 90]], [$this->odoo->records->writes[0][0], $this->odoo->records->writes[0][1], [...$this->odoo->records->writes[0][2], 'stage_id' => [6, 'Zur Abnahme']]]);
        self::assertSame('Zur Abnahme', $this->get(self::TICKET)['stage']);
        self::assertNull($this->get(self::TICKET.'/customer-message')['message']);
        self::assertSame([], $this->getStoredFiles());
        // The next message starts from scratch.
        $this->create();
    }

    public function testLinksChosenAttachmentsWithoutACopy(): void
    {
        $message = $this->create(ticket: self::TASK, attachmentIds: [800]);

        $this->confirm($message);

        self::assertResponseIsSuccessful();
        self::assertSame(['screenshot.png'], $this->get(self::TASK.'/conversation')['messages'][0]['attachments']);
        self::assertCount(1, $this->odoo->records->models['ir.attachment']);
        self::assertSame([], $this->odoo->records->writes);
    }

    /**
     * @param \Closure(self, string): void $change
     */
    #[DataProvider('provideChanges')]
    public function testSendsOnlyWhatTheUserHasSeen(\Closure $change): void
    {
        $message = $this->create(ticket: self::TASK, attachmentIds: [800]);
        $sending = $this->get($message.'/sending');
        $change($this, $message);

        $this->confirm($message, $sending);

        $this->assertProblem(409, 'message_changed');
        self::assertSame(0, $this->countCalls(self::TASK_CALL));
        $this->confirm($message);
        self::assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{\Closure(self, string): void}>
     */
    public static function provideChanges(): iterable
    {
        yield 'text' => [static fn (self $test, string $message) => $test->send('PUT', $message, ['version' => 2, 'text' => 'Other', 'attachmentIds' => [800]])];
        yield 'new file' => [static fn (self $test, string $message) => $test->upload($message.'/files')];
        yield 'recipient' => [static function (self $test): void {
            $test->odoo->records->models['mail.followers'][3]['subtype_ids'] = [1];
        }];
        yield 'attachment' => [static function (self $test): void {
            $test->odoo->records->models['ir.attachment'][0]['name'] = 'other.png';
        }];
        yield 'stage' => [static function (self $test): void {
            $test->odoo->records->models['project.task'][0]['stage_id'] = [13, 'Review'];
        }];
    }

    public function testChangeWhileOdooIsAskedStopsTheMessage(): void
    {
        $message = $this->create();
        $sending = $this->get($message.'/sending');
        $this->odoo->onRequest = function (string $path): void {
            // The last call before the message is locked.
            if ('/json/2/helpdesk.stage/search_read' === $path) {
                self::getContainer()->get(\Doctrine\DBAL\Connection::class)->executeStatement('UPDATE customer_message SET version = version + 1');
            }
        };

        $this->confirm($message, $sending);

        $this->assertProblem(409, 'message_changed');
        self::assertSame(0, $this->countCalls(self::TICKET_CALL));
    }

    public function testNeedsARecipient(): void
    {
        $this->send('PUT', '/api/tickets/project/7010/entry');
        $message = $this->create(ticket: '/api/tickets/project/7010');

        $this->confirm($message);

        $this->assertProblem(422, 'message_without_recipients');
        self::assertSame(0, $this->countCalls(self::TASK_CALL));
    }

    public function testMissingAttachmentStopsTheMessage(): void
    {
        $message = $this->create(ticket: self::TASK, attachmentIds: [800, 999]);

        $this->send('GET', $message.'/sending');

        $this->assertProblem(409, 'message_attachment_missing');
    }

    public function testRefusesAStageThatIsNotOffered(): void
    {
        $message = $this->create();

        foreach ([1, 2, 3, 10] as $stage) {
            $this->confirm($message, stage: $stage);
            $this->assertProblem(422, 'stage_unavailable');
        }

        self::assertSame(0, $this->countCalls(self::TICKET_CALL));
    }

    public function testRefusedFileStopsTheMessage(): void
    {
        $message = $this->create();
        $this->upload($message.'/files');
        $this->odoo->errors['/json/2/ir.attachment/create'] = [422, '{"message":"Not this one."}'];

        $this->confirm($message);

        $this->assertProblem(422, 'files_rejected');
        self::assertSame(0, $this->countCalls(self::TICKET_CALL));
        self::assertSame('waiting', $this->get(self::TICKET.'/customer-message')['message']['state']);
    }

    public function testRefusedMessageStaysADraft(): void
    {
        $message = $this->create();
        $this->odoo->errors[self::TICKET_CALL] = [403, '{"message":"You may not write here."}'];

        $this->confirm($message, stage: 5);

        $this->assertProblem(422, 'message_rejected');
        self::assertSame('You may not write here.', $this->json()['detail']);
        $this->odoo->errors = [];
        self::assertSame('Text', $this->get(self::TICKET.'/customer-message')['message']['text']);
        // Another choice replaces the one of the first attempt.
        $this->confirm($message);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->odoo->records->writes);
    }

    public function testLostAnswerSendsNoSecondMessageAndStillChangesTheStage(): void
    {
        $message = $this->create();
        $this->odoo->losesNoteAnswer = true;
        $sending = $this->get($message.'/sending');
        $this->confirm($message, $sending, 5);
        $this->assertProblem(502, 'message_unclear');
        $this->odoo->losesNoteAnswer = false;

        $draft = $this->get(self::TICKET.'/customer-message')['message'];
        self::assertSame(['unclear', 'Text'], [$draft['state'], $draft['text']]);
        self::assertStringStartsWith('2026-12-30T12:01:00', $draft['checkableAt']);
        self::assertSame('unclear', array_column($this->get('/api/tickets')['tickets'], 'customerMessage', 'id')[100]);
        $this->confirm($message, $sending, 5);
        $this->assertProblem(409, 'message_locked');
        $this->send('PUT', $message, ['version' => 2, 'text' => 'Other', 'attachmentIds' => []]);
        $this->assertProblem(409, 'message_locked');
        $this->send('POST', $message.'/check');
        $this->assertProblem(409, 'message_may_be_posting');

        self::mockTime('2026-12-30 12:01:00');
        $this->send('POST', $message.'/check');

        self::assertSame(['sent' => true, 'stageProblem' => null], $this->json());
        self::assertSame('Warten auf Kundeninfo', $this->get(self::TICKET)['stage']);
        self::assertSame(1, $this->countCalls(self::TICKET_CALL));
        self::assertNull($this->get(self::TICKET.'/customer-message')['message']);
    }

    public function testMessageThatNeverArrivedIsADraftAgain(): void
    {
        $message = $this->create();
        $this->odoo->errors[self::TICKET_CALL] = [502, '<html>'];
        $this->confirm($message);
        $this->assertProblem(502, 'message_unclear');
        $this->odoo->errors = [];
        self::mockTime('2026-12-30 12:01:00');

        $this->send('POST', $message.'/check');

        self::assertSame(['sent' => false, 'stageProblem' => null], $this->json());
        self::assertSame('waiting', $this->get(self::TICKET.'/customer-message')['message']['state']);
        // Nothing is sent by itself.
        self::assertSame(1, $this->countCalls(self::TICKET_CALL));
        $this->confirm($message);
        self::assertResponseIsSuccessful();
    }

    public function testSendingAgainDoesNothing(): void
    {
        $message = $this->create();
        $sending = $this->get($message.'/sending');
        $this->confirm($message, $sending);
        $this->confirm($message, $sending);

        self::assertSame(['sent' => true, 'stageProblem' => null], $this->json());
        self::assertSame(1, $this->countCalls(self::TICKET_CALL));
    }

    public function testFailedStageDoesNotUndoTheMessage(): void
    {
        $message = $this->create();
        $this->odoo->errors[self::WRITE_CALL] = [403, '{"message":"No."}'];

        $this->confirm($message, stage: 6);

        self::assertSame(['sent' => true, 'stageProblem' => 'failed'], $this->json());
        self::assertSame('New', $this->get(self::TICKET)['stage']);
        self::assertNull($this->get(self::TICKET.'/customer-message')['message']);
    }

    public function testStageChangedWhileSendingStays(): void
    {
        $message = $this->create();
        $this->odoo->onRequest = function (string $path): void {
            if (self::TICKET_CALL === $path) {
                $this->odoo->records->models['helpdesk.ticket'][0]['stage_id'] = [3, 'Neu ohne Mail'];
            }
        };

        $this->confirm($message, stage: 6);

        self::assertSame(['sent' => true, 'stageProblem' => 'changed_meanwhile'], $this->json());
        self::assertSame([], $this->odoo->records->writes);
    }

    public function testLostAnswerOfTheStageIsNoProblem(): void
    {
        $message = $this->create();
        $this->odoo->losesWriteAnswer = true;

        $this->confirm($message, stage: 4);

        self::assertSame(['sent' => true, 'stageProblem' => null], $this->json());
        self::assertSame('🔵 In Bearbeitung', $this->get(self::TICKET)['stage']);
    }

    public function testCompletionIsNeverLowered(): void
    {
        $this->odoo->records->models['helpdesk.ticket'][0]['completion_percentage'] = 50;
        $message = $this->create();

        $this->confirm($message, stage: 4);

        self::assertResponseIsSuccessful();
        self::assertArrayNotHasKey('completion_percentage', $this->odoo->records->writes[0][2]);
    }

    public function testNoteChangesTheStage(): void
    {
        $this->ai->answer['stage'] = 'in_progress';
        $this->send('POST', self::TICKET.'/notes/suggestion', ['text' => 'started']);
        $stage = $this->json()['stage'];
        self::assertSame([1, 4], [$stage['current']['id'], $stage['proposed']]);

        $this->send('POST', $this->createNote().'/posting', ['stage' => ['id' => 4, 'seen' => 1]]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('🔵 In Bearbeitung', $this->get(self::TICKET)['stage']);
        self::assertSame(10, $this->odoo->records->writes[0][2]['completion_percentage']);
    }

    public function testNoteIsPostedWithoutTheStageIfItChangedMeanwhile(): void
    {
        $this->send('POST', $this->createNote().'/posting', ['stage' => ['id' => 4, 'seen' => 3]]);

        self::assertResponseIsSuccessful();
        self::assertSame(['stageProblem' => 'changed_meanwhile'], $this->json());
        self::assertTrue($this->get(self::TICKET.'/conversation')['messages'][0]['internal']);
        self::assertSame([], $this->odoo->records->writes);
    }

    public function testRefusedNoteForgetsItsStage(): void
    {
        $note = $this->createNote();
        $this->odoo->errors[self::TICKET_CALL] = [403, '{"message":"No."}'];
        $this->send('POST', $note.'/posting', ['stage' => ['id' => 5, 'seen' => 1]]);
        $this->assertProblem(422, 'note_rejected');
        $this->odoo->errors = [];

        $this->send('POST', $note.'/posting');

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->odoo->records->writes);
    }

    public function testRepeatedNoteKeepsItsStage(): void
    {
        $note = $this->createNote();
        $this->odoo->losesNoteAnswer = true;
        $this->send('POST', $note.'/posting', ['stage' => ['id' => 5, 'seen' => 1]]);
        $this->assertProblem(502, 'note_unclear');
        $this->odoo->losesNoteAnswer = false;
        self::mockTime('2026-12-30 12:01:00');

        $this->send('POST', $note.'/posting');

        self::assertResponseStatusCodeSame(204);
        self::assertSame('Warten auf Kundeninfo', $this->get(self::TICKET)['stage']);
    }

    private function createNote(): string
    {
        $this->send('POST', self::TICKET.'/notes', ['text' => 'Started']);
        self::assertResponseStatusCodeSame(201);

        return '/api/ticket-notes/'.$this->json()['id'];
    }

    /**
     * @param list<int> $attachmentIds
     *
     * @return string the path of the message
     */
    private function create(string $text = 'Text', ?string $stage = null, string $ticket = self::TICKET, array $attachmentIds = []): string
    {
        $this->send('POST', $ticket.'/customer-message', ['text' => $text, 'proposedStage' => $stage]);
        self::assertResponseStatusCodeSame(201);
        $message = '/api/customer-messages/'.$this->json()['id'];

        if ([] !== $attachmentIds) {
            $this->send('PUT', $message, ['version' => 1, 'text' => $text, 'attachmentIds' => $attachmentIds]);
            self::assertResponseIsSuccessful();
        }

        return $message;
    }

    /**
     * @param array<mixed>|null $sending what the user has seen, null for the current state
     */
    private function confirm(string $message, ?array $sending = null, ?int $stage = null): void
    {
        $sending ??= $this->get($message.'/sending');
        $this->send('POST', $message.'/sending', ['state' => $sending['state'], 'stage' => $stage]);
    }

    private function countCalls(string $path): int
    {
        return \count(array_keys($this->odoo->requestedPaths, $path, true));
    }
}
