<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Routing\RouterInterface;

final class McpFileTest extends ApiTestCase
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

    public function testFileGoesToADraftWithoutALogin(): void
    {
        $draft = $this->createDraft();
        $upload = $this->call('prepare_upload', ['draft' => $draft]);

        self::assertMatchesRegularExpression('~^curl --silent --show-error --form \'file=@"PATH"\' \'https://[^ \']+/api/file-uploads/[\w-]{43}\'$~', $upload['command']);
        self::assertStringNotContainsString($this->token, $upload['command']);
        self::assertSame('2027-01-01T12:10:00+01:00', $upload['expiresAt']);

        $this->client->getCookieJar()->clear();
        $this->upload($this->getAddress($upload), 'plan.txt', 'The plan');
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['upload' => $upload['upload'], 'name' => 'plan.txt', 'size' => 8], $this->json());

        $this->signIn('anna');
        self::assertSame(['plan.txt'], array_column($this->get('/api/ticket-drafts/'.$draft)['files'], 'name'));
        self::assertSame(['prepare_upload', 'create_draft'], array_column($this->get('/api/ticket-drafts/'.$draft.'/mcp-calls'), 'tool'));
    }

    public function testAddressWorksOnceAndForTenMinutes(): void
    {
        $draft = $this->createDraft();
        $upload = $this->call('prepare_upload', ['draft' => $draft]);
        $late = $this->call('prepare_upload', ['draft' => $draft]);
        self::mockTime('2027-01-01 12:10:00');
        $this->upload($this->getAddress($upload));
        self::assertResponseStatusCodeSame(201);

        $this->upload($this->getAddress($upload), 'second.txt');
        $this->assertProblem(409, 'upload_used');
        self::assertStringContainsString('Upload '.$upload['upload'].' already has a file.', $this->json()['detail']);

        self::mockTime('2027-01-01 12:10:01');
        $this->upload($this->getAddress($late));
        $this->assertProblem(404, 'upload_not_found');
        $this->upload('/api/file-uploads/'.str_repeat('a', 43));
        $this->assertProblem(404, 'upload_not_found');
        self::assertCount(1, $this->getStoredFiles());
    }

    #[DataProvider('provideRefusedFiles')]
    public function testRefusedFileDoesNotUseTheAddress(int $status, string $code, string $name, string $content): void
    {
        foreach ([['draft' => $this->createDraft()], ['number' => '7001']] as $target) {
            $address = $this->getAddress($this->call('prepare_upload', $target));
            $this->upload($address, $name, $content);
            $this->assertProblem($status, $code);

            $this->upload($address);
            self::assertResponseStatusCodeSame(201);
        }

        self::assertCount(2, $this->getStoredFiles());
    }

    /**
     * @return iterable<string, array{int, string, string, string}>
     */
    public static function provideRefusedFiles(): iterable
    {
        yield 'type' => [422, 'file_type_not_allowed', 'run.sh', 'echo'];
        yield 'content' => [422, 'file_content_mismatch', 'a.png', 'echo'];
        yield 'size' => [413, 'file_too_large', 'a.txt', str_repeat('a', 10 * 1024 * 1024 + 1)];
        yield 'empty' => [422, 'file_empty', 'a.txt', ''];
    }

    public function testRequestWithoutAFileIsRefused(): void
    {
        $this->send('POST', $this->getAddress($this->call('prepare_upload', ['number' => '7001'])));

        $this->assertProblem(422, 'file_missing');
    }

    public function testAddressDoesNotOutliveItsPermission(): void
    {
        $ticket = $this->getAddress($this->call('prepare_upload', ['number' => '7001']));
        $this->send('PATCH', self::TASK.'/entry', ['released' => false]);
        $this->upload($ticket);
        $this->assertProblem(403, 'ticket_not_released');

        $id = $this->createDraft();
        $draft = $this->getAddress($this->call('prepare_upload', ['draft' => $id]));
        $this->send('PATCH', '/api/ticket-drafts/'.$id, ['archived' => true]);
        $this->upload($draft);
        $this->assertProblem(409, 'draft_archived');

        $this->send('DELETE', '/api/ticket-drafts/'.$id);
        $this->upload($draft);
        $this->assertProblem(404, 'upload_not_found');
        self::assertSame([], $this->getStoredFiles());
    }

    public function testDraftWhoseTicketIsBeingCreatedTakesNoFile(): void
    {
        $address = $this->getAddress($this->call('prepare_upload', ['draft' => $this->createDraft()]));
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE ticket_draft SET state = 'creating', creation_started_at = '2027-01-01 12:00:00'");

        $this->upload($address);

        $this->assertProblem(409, 'draft_locked');
        self::assertSame([], $this->getStoredFiles());
    }

    public function testNoOtherEndpointWorksWithoutALogin(): void
    {
        $this->client->getCookieJar()->clear();
        $open = [];

        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $route) {
            $path = (string) preg_replace('~\{\w+\}~', '1', $route->getPath());

            if (!str_starts_with($path, '/api/')) {
                continue;
            }

            foreach ([] === $route->getMethods() ? ['GET'] : $route->getMethods() as $method) {
                $this->client->request($method, $path);

                if (401 !== $this->client->getResponse()->getStatusCode()) {
                    $open[] = $route->getPath();
                }
            }
        }

        sort($open);
        self::assertSame(['/api/doc', '/api/doc.json', '/api/file-uploads/{token}', '/api/health', '/api/login'], array_values(array_unique($open)));
    }

    public function testAddressEndsWithTheToken(): void
    {
        $address = $this->getAddress($this->call('prepare_upload', ['number' => '7001']));
        $this->token = $this->createToken();
        $this->upload($address);
        $this->assertProblem(404, 'upload_not_found');

        $address = $this->getAddress($this->call('prepare_upload', ['number' => '7001']));
        $this->send('DELETE', '/api/me/mcp-token');
        $this->upload($address);
        $this->assertProblem(404, 'upload_not_found');
    }

    public function testAddressNeedsAReleaseOrAnOwnDraft(): void
    {
        $id = $this->createDraft();
        $this->assertToolError('Pass either a draft or the number', $this->callTool($this->token, 'prepare_upload'));
        $this->assertToolError('Pass either a draft or the number', $this->callTool($this->token, 'prepare_upload', ['draft' => $id, 'number' => '7001']));

        $this->signIn('ben');
        $this->token = $this->createToken();
        $this->assertToolError('There is no such draft.', $this->callTool($this->token, 'prepare_upload', ['draft' => $id]));
        $this->assertToolError('has not released ticket', $this->callTool($this->token, 'prepare_upload', ['number' => '7001']));
    }

    public function testNoteTakesItsFilesToOdoo(): void
    {
        $files = [$this->sendFile('a.txt'), $this->sendFile('b.txt')];
        // Not a waiting file of the ticket.
        self::assertSame([], $this->get(self::TASK.'/files'));

        $first = $this->post('See the files', $files);

        $message = $this->get(self::TASK.'/conversation')['messages'][0];
        self::assertSame($first['structuredContent']['message'], $message['id']);
        self::assertSame(['a.txt', 'b.txt'], $message['attachments']);
        self::assertSame([], $this->getStoredFiles());

        // The answer got lost on the way to Claude.
        self::assertSame($first['structuredContent'], $this->post('See the files', array_reverse($files))['structuredContent']);
        $this->assertToolError('Files cannot be added to a note that exists.', $this->post('See the files', [$files[0]]));
        $this->assertToolError('There is no file for upload '.$files[0], $this->post('Another note', [$files[0]]));
        self::assertSame(1, $this->countPosts());
    }

    public function testLostAnswerLeadsToNoSecondNote(): void
    {
        $file = $this->sendFile('a.txt');
        $this->odoo->losesNoteAnswer = true;
        $this->assertToolError('Send exactly the same text again', $this->post('See the file', [$file]));
        $this->odoo->losesNoteAnswer = false;

        // The file stays with its note, however long that takes.
        self::mockTime('2027-01-01 14:00:00');
        $this->get('/api/tickets');
        self::assertCount(1, $this->getStoredFiles());
        self::assertArrayHasKey('structuredContent', $this->post('See the file', [$file]));
        self::assertSame(1, $this->countPosts());
        self::assertSame([], $this->getStoredFiles());
    }

    public function testRefusedNoteGivesItsFilesBack(): void
    {
        $file = $this->sendFile('a.txt');
        $this->odoo->errors[self::NOTE_CALL] = [403, '{"message":"You may not write here."}'];
        $this->assertToolError('You may not write here.', $this->post('See the file', [$file]));
        self::assertSame([], $this->get(self::TASK.'/notes'));
        $this->odoo->errors = [];

        self::assertArrayHasKey('structuredContent', $this->post('See the file again', [$file]));
        self::assertSame(['a.txt'], $this->get(self::TASK.'/conversation')['messages'][0]['attachments']);
    }

    public function testUnusableFilesLeadToNoNote(): void
    {
        $file = $this->sendFile('a.txt');
        $empty = $this->call('prepare_upload', ['number' => '7001'])['upload'];
        $this->send('PUT', '/api/tickets/project/7010/entry', ['released' => true]);
        $other = $this->sendFile('b.txt', '7010');
        $ofDraft = $this->call('prepare_upload', ['draft' => $this->createDraft()]);
        $this->upload($this->getAddress($ofDraft));

        foreach ([$empty, $other, $ofDraft['upload'], 999_999] as $id) {
            $this->assertToolError('There is no file for upload '.$id, $this->post('See the files', [$file, $id]));
        }

        $this->assertToolError('10 files at most', $this->post('See the files', range(1, 11)));
        self::assertSame(0, $this->countPosts());
        self::assertSame([], $this->get(self::TASK.'/notes'));
        self::assertArrayHasKey('structuredContent', $this->post('See the files', [$file]));
    }

    public function testFilesOfAnotherUserAreUnknown(): void
    {
        $file = $this->sendFile('a.txt');
        $this->signIn('ben');
        $this->token = $this->createToken();
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);

        $this->assertToolError('There is no file for upload '.$file, $this->post('See the file', [$file]));
    }

    public function testFileNobodyNeedsIsDeletedAfterAnHour(): void
    {
        $file = $this->sendFile('a.txt');
        self::mockTime('2027-01-01 13:00:00');
        $this->get('/api/tickets');
        self::assertCount(1, $this->getStoredFiles());

        self::mockTime('2027-01-01 13:00:01');
        $this->get('/api/tickets');
        self::assertSame([], $this->getStoredFiles());
        $this->assertToolError('There is no file for upload '.$file, $this->post('See the file', [$file]));
    }

    public function testFileOfADraftStays(): void
    {
        $id = $this->createDraft();
        $this->upload($this->getAddress($this->call('prepare_upload', ['draft' => $id])));
        self::mockTime('2027-01-02 12:00:00');
        $this->get('/api/tickets');

        self::assertCount(1, $this->get('/api/ticket-drafts/'.$id)['files']);
        self::assertCount(1, $this->getStoredFiles());
    }

    private function createDraft(): int
    {
        return $this->call('create_draft', ['title' => 'Login'])['draft'];
    }

    /**
     * @return int the number of the upload
     */
    private function sendFile(string $name, string $ticket = '7001'): int
    {
        $upload = $this->call('prepare_upload', ['number' => $ticket]);
        $this->upload($this->getAddress($upload), $name);
        self::assertResponseStatusCodeSame(201);

        return $upload['upload'];
    }

    /**
     * @param array<mixed> $upload
     */
    private function getAddress(array $upload): string
    {
        self::assertSame(1, preg_match("~https://[^']+~", (string) $upload['command'], $matches));

        return (string) parse_url($matches[0], \PHP_URL_PATH);
    }

    /**
     * @param list<int> $files
     *
     * @return array<mixed>
     */
    private function post(string $text, array $files): array
    {
        return $this->callTool($this->token, 'post_note', ['number' => '7001', 'text' => $text, 'files' => $files]);
    }

    private function countPosts(): int
    {
        return \count(array_keys($this->odoo->requestedPaths, self::NOTE_CALL, true));
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<mixed>
     */
    private function call(string $tool, array $arguments): array
    {
        $answer = $this->callTool($this->token, $tool, $arguments);
        self::assertArrayHasKey('structuredContent', $answer, (string) json_encode($answer));

        return $answer['structuredContent'];
    }
}
