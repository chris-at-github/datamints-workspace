<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class TicketFileTransferTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';
    private const string NOTE_CALL = '/json/2/project.task/message_post';
    private const string UPLOAD_CALL = '/json/2/ir.attachment/create';

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-29 12:00:00');
        $this->signIn('anna');
    }

    /**
     * @param array{type: string, id: int} $target
     */
    #[DataProvider('provideTargets')]
    public function testFilesOfADraftArriveOnItsTicket(array $target, string $ticket): void
    {
        $this->send('POST', '/api/ticket-drafts', ['title' => 'Login fails']);
        $draft = '/api/ticket-drafts/'.$this->json()['id'];
        $this->sendToDraft('PATCH', $draft, '', ['target' => $target]);
        $this->upload($draft.'/files', 'first.txt', 'One');
        $this->upload($draft.'/files', 'second.txt', 'Two!');
        $this->sendToDraft('POST', $draft, '/ticket');
        self::assertResponseIsSuccessful();

        // They wait on the ticket, also if the browser was closed now.
        self::assertSame(['waiting', 'waiting'], array_column($this->get($ticket.'/files'), 'state'));
        self::assertSame(['files' => [], 'refusal' => null], $this->transfer($ticket));

        $conversation = $this->get($ticket.'/conversation');
        self::assertCount(1, $conversation['messages']);
        self::assertTrue($conversation['messages'][0]['internal']);
        self::assertSame('<p>Files added</p>', $conversation['messages'][0]['html']);
        self::assertSame(['first.txt', 'second.txt'], $conversation['messages'][0]['attachments']);
        self::assertSame([3, 4], array_column($conversation['attachments'], 'size'));
        self::assertSame([], $this->getStoredFiles());
    }

    /**
     * @return iterable<string, array{array{type: string, id: int}, string}>
     */
    public static function provideTargets(): iterable
    {
        yield 'helpdesk' => [['type' => 'helpdesk', 'id' => 5], '/api/tickets/helpdesk/103'];
        yield 'project' => [['type' => 'project', 'id' => 40], '/api/tickets/project/7012'];
    }

    public function testFilesAreHiddenUntilTheNoteExists(): void
    {
        $this->addFile();
        $this->odoo->onRequest = function (string $path): void {
            if (self::NOTE_CALL === $path) {
                $attachment = $this->getLastAttachment();
                self::assertSame(['mail.compose.message', 0], [$attachment['res_model'], $attachment['res_id']]);
            }
        };

        $this->transfer();

        self::assertSame(1, $this->countCalls(self::NOTE_CALL));
        self::assertSame(['project.task', 7001], [$this->getLastAttachment()['res_model'], $this->getLastAttachment()['res_id']]);
    }

    public function testNothingToTransfer(): void
    {
        self::assertSame(['files' => [], 'refusal' => null], $this->transfer());
        self::assertSame(['files' => [], 'refusal' => null], $this->transfer('/api/tickets/project/999'));
        self::assertSame(0, $this->countCalls(self::NOTE_CALL));
    }

    public function testFilesOfAnotherUserStay(): void
    {
        $this->addFile();
        $this->signIn('ben');

        self::assertSame(['files' => [], 'refusal' => null], $this->transfer());

        self::assertSame(0, $this->countCalls(self::NOTE_CALL));
        self::assertCount(1, $this->getStoredFiles());
    }

    public function testRefusedFileStaysWhileOthersArrive(): void
    {
        $this->addFile('bad.txt');
        $this->addFile('good.txt');
        $this->odoo->errors[self::UPLOAD_CALL] = [422, '{"message":"Not this one."}'];
        $this->odoo->onRequest = function (string $path): void {
            // Only the first file is refused.
            if (self::UPLOAD_CALL === $path && 2 === $this->countCalls($path)) {
                $this->odoo->errors = [];
            }
        };

        $result = $this->transfer();

        self::assertSame('bad.txt: Not this one.', $result['refusal']);
        self::assertSame([['bad.txt', 'waiting']], array_map(static fn (array $file): array => [$file['name'], $file['state']], $result['files']));
        self::assertSame(['good.txt'], $this->get(self::TASK.'/conversation')['messages'][0]['attachments']);
    }

    public function testMissingLocalCopyIsNamed(): void
    {
        $this->addFile();
        $path = self::getContainer()->getParameter('kernel.project_dir').'/var/ticket-files-test/'.array_key_first($this->getStoredFiles());
        unlink($path);

        self::assertStringStartsWith('notes.txt: The local copy is missing', $this->transfer()['refusal']);
        self::assertSame(0, $this->countCalls(self::NOTE_CALL));
    }

    public function testRefusedNoteKeepsTheFilesForTheNextTry(): void
    {
        $this->addFile();
        $this->odoo->errors[self::NOTE_CALL] = [403, '{"message":"You may not write here."}'];

        $this->send('POST', self::TASK.'/files/transfer');

        $this->assertProblem(422, 'files_rejected');
        self::assertSame('You may not write here.', $this->json()['detail']);
        self::assertSame(['waiting'], array_column($this->get(self::TASK.'/files'), 'state'));

        $this->odoo->errors = [];
        self::assertSame([], $this->transfer()['files']);
        // Odoo has the file already.
        self::assertSame(1, $this->countCalls(self::UPLOAD_CALL));
    }

    public function testFileOdooHasCleanedUpIsSentAgain(): void
    {
        $this->addFile();
        $this->odoo->errors[self::NOTE_CALL] = [403, '{"message":"No"}'];
        $this->send('POST', self::TASK.'/files/transfer');
        $this->odoo->errors = [];
        array_pop($this->odoo->records->models['ir.attachment']);

        self::assertSame([], $this->transfer()['files']);

        self::assertSame(2, $this->countCalls(self::UPLOAD_CALL));
        self::assertSame(['notes.txt'], $this->get(self::TASK.'/conversation')['messages'][0]['attachments']);
    }

    public function testLostAnswerToTheUploadIsHarmless(): void
    {
        $this->addFile();
        $this->odoo->errors[self::UPLOAD_CALL] = [504, '<html>'];

        $this->send('POST', self::TASK.'/files/transfer');

        $this->assertProblem(502, 'odoo_error');
        self::assertSame(['waiting'], array_column($this->get(self::TASK.'/files'), 'state'));
        self::assertSame(0, $this->countCalls(self::NOTE_CALL));
    }

    public function testLostAnswerToTheNoteCreatesNoSecondNote(): void
    {
        $this->loseNoteAnswer();
        $this->addFile('later.txt');

        self::mockTime('2026-12-29 12:00:59');
        $this->send('POST', self::TASK.'/files/transfer');
        $this->assertProblem(409, 'transfer_may_be_running');

        self::mockTime('2026-12-29 12:01:00');
        self::assertSame([], $this->transfer()['files']);

        $messages = $this->get(self::TASK.'/conversation')['messages'];
        self::assertSame([['later.txt'], ['notes.txt']], array_column(\array_slice($messages, 0, 2), 'attachments'));
        self::assertSame(2, $this->countCalls(self::NOTE_CALL));
        self::assertSame([], $this->getStoredFiles());
    }

    public function testNoteThatNeverArrivedIsPostedAgain(): void
    {
        $this->addFile();
        $this->odoo->errors[self::NOTE_CALL] = [502, '<html>'];
        $this->send('POST', self::TASK.'/files/transfer');
        $this->assertProblem(502, 'transfer_unclear');

        $this->odoo->errors = [];
        self::mockTime('2026-12-29 12:01:00');

        self::assertSame([], $this->transfer()['files']);
        self::assertSame(1, $this->countCalls(self::UPLOAD_CALL));
        self::assertSame(['notes.txt'], $this->get(self::TASK.'/conversation')['messages'][0]['attachments']);
    }

    public function testUnclearFilesStayUnclearWithoutOdoo(): void
    {
        $this->loseNoteAnswer();
        self::mockTime('2026-12-29 12:01:00');
        $this->odoo->reachable = false;

        $this->send('POST', self::TASK.'/files/transfer');

        $this->assertProblem(503, 'odoo_unreachable');
        self::assertSame(['unclear'], array_column($this->get(self::TASK.'/files'), 'state'));
    }

    /**
     * A second click while the first request talks to Odoo.
     */
    public function testSecondTransferIsRefused(): void
    {
        $this->addFile();
        $states = [];
        $this->odoo->onRequest = function (string $path) use (&$states): void {
            if (self::UPLOAD_CALL === $path) {
                $states = self::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT state FROM ticket_file');
                self::getContainer()->get(Connection::class)->executeStatement("UPDATE ticket_file SET transfer_started_at = '2026-12-29 12:02:00'");
            }
        };

        // A later transfer took over, so this one posts nothing.
        $this->send('POST', self::TASK.'/files/transfer');

        self::assertSame(['transferring'], $states);
        self::assertSame(0, $this->countCalls(self::NOTE_CALL));
        $this->send('POST', self::TASK.'/files/transfer');
        $this->assertProblem(409, 'transfer_may_be_running');
    }

    private function loseNoteAnswer(): void
    {
        $this->addFile();
        $this->odoo->losesNoteAnswer = true;
        $this->send('POST', self::TASK.'/files/transfer');
        $this->assertProblem(502, 'transfer_unclear');
        self::assertSame(['unclear'], array_column($this->get(self::TASK.'/files'), 'state'));
        $this->odoo->losesNoteAnswer = false;
    }

    private function addFile(string $name = 'notes.txt'): void
    {
        $this->send('PUT', self::TASK.'/entry');
        $this->upload(self::TASK.'/files', $name);
        self::assertResponseStatusCodeSame(201);
    }

    /**
     * @return array<mixed>
     */
    private function transfer(string $ticket = self::TASK): array
    {
        $this->send('POST', $ticket.'/files/transfer');
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    private function countCalls(string $path): int
    {
        return \count(array_keys($this->odoo->requestedPaths, $path, true));
    }

    /**
     * @return array<string, mixed>
     */
    private function getLastAttachment(): array
    {
        return array_slice($this->odoo->records->models['ir.attachment'], -1)[0];
    }
}
