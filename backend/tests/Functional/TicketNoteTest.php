<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class TicketNoteTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';
    private const string NOTE_CALL = '/json/2/project.task/message_post';
    private const string UPLOAD_CALL = '/json/2/ir.attachment/create';

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-30 12:00:00');
        $this->signIn('anna');
        $this->send('PUT', self::TASK.'/entry');
    }

    #[DataProvider('provideTickets')]
    public function testPostsAnInternalNoteWithFiles(string $ticket): void
    {
        $this->send('PUT', $ticket.'/entry');
        $note = $this->create("Checked the **log**\n\n- one", $ticket);
        $this->upload($note.'/files', 'first.txt', 'One');
        $this->upload($note.'/files', 'second.txt', 'Two!');
        self::assertSame(['first.txt', 'second.txt'], array_column($this->get($ticket.'/notes')[0]['files'], 'name'));
        // They belong to the note and are not transferred on their own.
        self::assertSame([], $this->get($ticket.'/files'));

        $this->send('POST', $note.'/posting');

        self::assertResponseStatusCodeSame(204);
        $message = $this->get($ticket.'/conversation')['messages'][0];
        self::assertTrue($message['internal']);
        self::assertSame("<p>Checked the <strong>log</strong></p>\n<ul><li>one</li></ul>", $message['html']);
        self::assertSame(['first.txt', 'second.txt'], $message['attachments']);
        self::assertSame([], $this->get($ticket.'/notes'));
        self::assertSame([], $this->getStoredFiles());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTickets(): iterable
    {
        yield 'helpdesk ticket' => ['/api/tickets/helpdesk/100'];
        yield 'task' => [self::TASK];
    }

    public function testNobodyIsAddressed(): void
    {
        $this->send('POST', $this->create().'/posting');

        $message = array_slice($this->odoo->records->models['mail.message'], -1)[0];
        self::assertSame([2, 'Note'], $message['subtype_id']);
        self::assertSame([], $message['partner_ids']);
    }

    public function testNothingReachesOdooBeforePosting(): void
    {
        $this->odoo->requestedPaths = [];
        $note = $this->create('First');
        $this->upload($note.'/files');
        $this->send('PUT', $note, ['text' => ' Second ']);
        self::assertResponseStatusCodeSame(204);

        $notes = $this->get(self::TASK.'/notes');

        self::assertSame([], $this->odoo->requestedPaths);
        self::assertSame(['Second'], array_column($notes, 'text'));
        self::assertSame(['waiting'], array_column($notes, 'state'));
    }

    public function testPostingCountsAsActivity(): void
    {
        $note = $this->create();
        self::mockTime('2026-12-30 13:00:00');

        $this->send('POST', $note.'/posting');

        self::assertStringStartsWith('2026-12-30T13:00:00', $this->get('/api/tickets')['tickets'][0]['lastActivityAt']);
    }

    public function testRefusedFileStopsTheNote(): void
    {
        $note = $this->create();
        $this->upload($note.'/files', 'good.txt');
        $this->upload($note.'/files', 'bad.txt');
        $this->odoo->onRequest = function (string $path): void {
            if (self::UPLOAD_CALL === $path && 2 === $this->countCalls($path)) {
                $this->odoo->errors[self::UPLOAD_CALL] = [422, '{"message":"Not this one."}'];
            }
        };

        $this->send('POST', $note.'/posting');

        $this->assertProblem(422, 'files_rejected');
        self::assertSame('bad.txt: Not this one.', $this->json()['detail']);
        self::assertSame(0, $this->countCalls(self::NOTE_CALL));
        $waiting = $this->get(self::TASK.'/notes')[0];
        self::assertSame('waiting', $waiting['state']);

        $this->odoo->errors = [];
        $this->send('DELETE', '/api/ticket-files/'.$waiting['files'][1]['id']);
        self::assertResponseStatusCodeSame(204);
        $this->send('POST', $note.'/posting');
        self::assertResponseStatusCodeSame(204);
        self::assertSame(['good.txt'], $this->get(self::TASK.'/conversation')['messages'][0]['attachments']);
        // Odoo had the first file already.
        self::assertSame(2, $this->countCalls(self::UPLOAD_CALL));
    }

    public function testRefusedNoteCanBeChangedAndPostedAgain(): void
    {
        $note = $this->create();
        $this->upload($note.'/files');
        $this->odoo->errors[self::NOTE_CALL] = [403, '{"message":"You may not write here."}'];

        $this->send('POST', $note.'/posting');
        $this->assertProblem(422, 'note_rejected');
        self::assertSame('You may not write here.', $this->json()['detail']);

        $this->odoo->errors = [];
        // Odoo has cleaned up the file in the meantime.
        array_pop($this->odoo->records->models['ir.attachment']);
        $this->send('PUT', $note, ['text' => 'Changed']);
        $this->send('POST', $note.'/posting');
        self::assertResponseStatusCodeSame(204);
        $message = $this->get(self::TASK.'/conversation')['messages'][0];
        self::assertSame(['<p>Changed</p>', ['notes.txt']], [$message['html'], $message['attachments']]);
    }

    public function testLostAnswerCreatesNoSecondNote(): void
    {
        $note = $this->create();
        $this->upload($note.'/files');
        $this->odoo->losesNoteAnswer = true;
        $this->send('POST', $note.'/posting');
        $this->assertProblem(502, 'note_unclear');
        self::assertSame(['unclear'], array_column($this->get(self::TASK.'/notes'), 'state'));
        $this->odoo->losesNoteAnswer = false;

        self::mockTime('2026-12-30 12:00:59');
        $this->send('POST', $note.'/posting');
        $this->assertProblem(409, 'note_may_be_posting');

        self::mockTime('2026-12-30 12:01:00');
        $this->send('POST', $note.'/posting');
        self::assertResponseStatusCodeSame(204);

        self::assertSame(1, $this->countCalls(self::NOTE_CALL));
        self::assertSame([], $this->get(self::TASK.'/notes'));
        self::assertSame([], $this->getStoredFiles());
    }

    public function testNoteThatNeverArrivedIsPostedAgain(): void
    {
        $note = $this->create();
        $this->odoo->errors[self::NOTE_CALL] = [502, '<html>'];
        $this->send('POST', $note.'/posting');
        $this->assertProblem(502, 'note_unclear');

        $this->odoo->errors = [];
        self::mockTime('2026-12-30 12:01:00');
        $this->send('POST', $note.'/posting');

        self::assertResponseStatusCodeSame(204);
        self::assertSame('<p>Text</p>', $this->get(self::TASK.'/conversation')['messages'][0]['html']);
    }

    public function testUnclearNoteStaysLockedWithoutOdoo(): void
    {
        $note = $this->create();
        $this->upload($note.'/files');
        $file = '/api/ticket-files/'.$this->get(self::TASK.'/notes')[0]['files'][0]['id'];
        $this->odoo->losesNoteAnswer = true;
        $this->send('POST', $note.'/posting');
        self::mockTime('2026-12-30 12:05:00');
        $this->odoo->reachable = false;

        $this->send('POST', $note.'/posting');
        $this->assertProblem(503, 'odoo_unreachable');
        self::assertSame(['unclear'], array_column($this->get(self::TASK.'/notes'), 'state'));

        $this->send('PUT', $note, ['text' => 'Changed']);
        $this->assertProblem(409, 'note_locked');
        $this->upload($note.'/files');
        $this->assertProblem(409, 'note_locked');
        $this->send('DELETE', $note);
        $this->assertProblem(409, 'note_locked');
        $this->send('DELETE', $file);
        $this->assertProblem(409, 'file_locked');
    }

    public function testPostingAgainDoesNothing(): void
    {
        $note = $this->create();
        $this->send('POST', $note.'/posting');
        $this->send('POST', $note.'/posting');

        self::assertResponseStatusCodeSame(204);
        self::assertSame(1, $this->countCalls(self::NOTE_CALL));
    }

    /**
     * A second click while the first request talks to Odoo.
     */
    public function testLaterAttemptTakesOver(): void
    {
        $note = $this->create();
        $this->upload($note.'/files');
        $states = [];
        $this->odoo->onRequest = function (string $path) use (&$states): void {
            if (self::UPLOAD_CALL === $path) {
                $states = self::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT state FROM ticket_note');
                self::getContainer()->get(Connection::class)->executeStatement("UPDATE ticket_note SET posting_started_at = '2026-12-30 12:02:00'");
            }
        };

        $this->send('POST', $note.'/posting');

        $this->assertProblem(409, 'note_may_be_posting');
        self::assertSame(['posting'], $states);
        self::assertSame(0, $this->countCalls(self::NOTE_CALL));
    }

    public function testDiscardsANoteWithItsFiles(): void
    {
        $note = $this->create();
        $this->upload($note.'/files');

        $this->send('DELETE', $note);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->get(self::TASK.'/notes'));
        self::assertSame([], $this->getStoredFiles());
    }

    public function testNotesBelongToTheirUser(): void
    {
        $note = $this->create();
        $this->signIn('ben');
        $this->send('PUT', self::TASK.'/entry');

        self::assertSame([], $this->get(self::TASK.'/notes'));

        foreach (['PUT' => $note, 'DELETE' => $note, 'POST' => $note.'/posting'] as $method => $path) {
            $this->send($method, $path, 'PUT' === $method ? ['text' => 'Changed'] : null);
            $this->assertProblem(404, 'note_not_found');
        }

        $this->upload($note.'/files');
        $this->assertProblem(404, 'note_not_found');
    }

    public function testOnlyActiveTicketsOfTheList(): void
    {
        $this->send('POST', '/api/tickets/helpdesk/100/notes', ['text' => 'Text']);
        $this->assertProblem(404, 'ticket_not_in_list');

        $note = $this->create();
        $this->send('PATCH', self::TASK.'/entry', ['archived' => true]);
        $this->send('POST', self::TASK.'/notes', ['text' => 'Text']);
        $this->assertProblem(409, 'ticket_archived');
        $this->send('PUT', $note, ['text' => 'Changed']);
        $this->assertProblem(409, 'ticket_archived');
        $this->upload($note.'/files');
        $this->assertProblem(409, 'ticket_archived');
        $this->send('POST', $note.'/posting');
        $this->assertProblem(409, 'ticket_archived');
        self::assertSame(0, $this->countCalls(self::NOTE_CALL));
    }

    public function testTextIsChecked(): void
    {
        $this->send('POST', self::TASK.'/notes', ['text' => ' ']);

        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @return string the path of the note
     */
    private function create(string $text = 'Text', string $ticket = self::TASK): string
    {
        $this->send('POST', $ticket.'/notes', ['text' => $text]);
        self::assertResponseStatusCodeSame(201);

        return '/api/ticket-notes/'.$this->json()['id'];
    }

    private function countCalls(string $path): int
    {
        return \count(array_keys($this->odoo->requestedPaths, $path, true));
    }
}
