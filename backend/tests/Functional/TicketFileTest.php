<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;

final class TicketFileTest extends ApiTestCase
{
    private const string TASK = '/api/tickets/project/7001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn('anna');
    }

    public function testDraftKeepsItsFiles(): void
    {
        $draft = $this->createDraft();
        $this->upload($draft.'/files', "Kim\u{202e}/../notes.txt", 'Some notes');

        self::assertResponseStatusCodeSame(201);
        $file = $this->json();
        self::assertSame(['name' => 'notes.txt', 'mimeType' => 'text/plain', 'size' => 10, 'state' => 'waiting'], array_diff_key($file, ['id' => 0]));
        $this->upload($draft.'/files', 'second.md', '# Two');
        self::assertSame(['notes.txt', 'second.md'], array_column($this->get($draft)['files'], 'name'));
        self::assertSame(['# Two', 'Some notes'], self::sorted($this->getStoredFiles()));

        $this->send('DELETE', '/api/ticket-files/'.$file['id']);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['second.md'], array_column($this->get($draft)['files'], 'name'));
        self::assertSame(['# Two'], array_values($this->getStoredFiles()));
    }

    public function testDeletingADraftDeletesItsFiles(): void
    {
        $draft = $this->createDraft();
        $this->upload($draft.'/files');

        $this->send('DELETE', $draft);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->getStoredFiles());
    }

    public function testTicketOfTheListKeepsFiles(): void
    {
        $this->send('PUT', self::TASK.'/entry');

        $this->upload(self::TASK.'/files');

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['notes.txt'], array_column($this->get(self::TASK.'/files'), 'name'));
        self::assertSame([], $this->get('/api/tickets/helpdesk/100/files'));
    }

    public function testUploadIsAnActivity(): void
    {
        $draft = $this->createDraft();
        $this->send('PUT', self::TASK.'/entry');
        $connection = self::getContainer()->get(Connection::class);
        $connection->executeStatement("UPDATE ticket_draft SET last_activity_at = '2026-12-01 10:00:00'");
        $connection->executeStatement("UPDATE ticket_entry SET last_activity_at = '2026-12-01 10:00:00'");

        $this->upload($draft.'/files');
        $this->upload(self::TASK.'/files');

        $list = $this->get('/api/tickets');
        self::assertStringStartsNotWith('2026-12-01', $list['drafts'][0]['lastActivityAt']);
        self::assertStringStartsNotWith('2026-12-01', $list['tickets'][0]['lastActivityAt']);
    }

    public function testTicketHasToBeInTheListAndActive(): void
    {
        $this->upload(self::TASK.'/files');
        $this->assertProblem(404, 'ticket_not_in_list');

        $this->send('PUT', self::TASK.'/entry');
        $this->send('PATCH', self::TASK.'/entry', ['archived' => true]);
        $this->upload(self::TASK.'/files');

        $this->assertProblem(409, 'ticket_archived');
        self::assertSame([], $this->getStoredFiles());
    }

    #[DataProvider('provideRefusedFiles')]
    public function testRefusedFileIsNotStored(string $name, string $content, int $status, string $code): void
    {
        $this->upload($this->createDraft().'/files', $name, $content);

        $this->assertProblem($status, $code);
        self::assertSame([], $this->getStoredFiles());
    }

    /**
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function provideRefusedFiles(): iterable
    {
        yield 'type' => ['setup.exe', 'MZ', 422, 'file_type_not_allowed'];
        yield 'content' => ['image.png', 'MZ', 422, 'file_content_mismatch'];
        yield 'size' => ['large.txt', str_repeat('a', 10 * 1024 * 1024 + 1), 413, 'file_too_large'];
    }

    public function testRequestWithoutFile(): void
    {
        $this->client->request('POST', $this->createDraft().'/files');

        $this->assertProblem(422, 'file_missing');
    }

    public function testNumberOfFilesIsLimited(): void
    {
        $this->send('PUT', self::TASK.'/entry');

        foreach ([$this->createDraft(), self::TASK] as $path) {
            for ($number = 0; $number < 10; ++$number) {
                $this->upload($path.'/files');
                self::assertResponseStatusCodeSame(201);
            }

            $this->upload($path.'/files');
            $this->assertProblem(409, 'too_many_files');
        }

        self::assertCount(20, $this->getStoredFiles());
    }

    public function testLockedDraftTakesNoFiles(): void
    {
        $draft = $this->createDraft();
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE ticket_draft SET state = 'unclear'");

        $this->upload($draft.'/files');

        $this->assertProblem(409, 'draft_locked');
        self::assertSame([], $this->getStoredFiles());
    }

    public function testFileOnItsWayToOdooCannotBeRemoved(): void
    {
        $this->upload($this->createDraft().'/files');
        $id = $this->json()['id'];
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE ticket_file SET state = 'unclear'");

        $this->send('DELETE', '/api/ticket-files/'.$id);

        $this->assertProblem(409, 'file_locked');
        self::assertCount(1, $this->getStoredFiles());
    }

    public function testFilesOfAnotherUserAreUnknown(): void
    {
        $draft = $this->createDraft();
        $this->send('PUT', self::TASK.'/entry');
        $this->upload(self::TASK.'/files');
        $id = $this->json()['id'];

        $this->signIn('ben');
        $this->send('PUT', self::TASK.'/entry');

        self::assertSame([], $this->get(self::TASK.'/files'));
        $this->send('DELETE', '/api/ticket-files/'.$id);
        $this->assertProblem(404, 'file_not_found');
        $this->upload($draft.'/files');
        $this->assertProblem(404, 'draft_not_found');
    }

    public function testFilesNeedLogin(): void
    {
        $this->client->getCookieJar()->clear();

        $this->upload(self::TASK.'/files');

        $this->assertProblem(401, 'not_authenticated');
    }

    /**
     * @return string the path of the draft
     */
    private function createDraft(): string
    {
        $this->send('POST', '/api/ticket-drafts', ['title' => 'Login fails']);
        self::assertResponseStatusCodeSame(201);

        return '/api/ticket-drafts/'.$this->json()['id'];
    }

    /**
     * @param array<string, string> $contents
     *
     * @return list<string>
     */
    private static function sorted(array $contents): array
    {
        sort($contents);

        return $contents;
    }
}
