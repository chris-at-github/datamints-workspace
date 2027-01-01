<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Exception\Ai\AiAccessDeniedException;
use App\Exception\Ai\AiAnswerException;
use App\Exception\Ai\AiConfigurationException;
use App\Exception\Ai\AiException;
use App\Exception\Ai\AiRefusedException;
use App\Exception\Ai\AiRequestException;
use App\Exception\Ai\AiUnavailableException;
use App\Tests\Support\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\RequestStack;

final class TicketPreparationTest extends ApiTestCase
{
    private const array TEXTS = ['title', 'description', 'internalDescription', 'aiFeedback'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn('anna');
    }

    public function testPreparesTheRawText(): void
    {
        $path = $this->create(['rawText' => 'Kim called.']);

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);

        self::assertResponseIsSuccessful();
        $draft = $this->json();
        self::assertSame(['Prepared title', "## Ziel\nPrepared description", 'Prepared internal description', 'The deadline is missing.'], $this->getTexts($draft));
        self::assertSame('Kim called.', $draft['rawText']);
        self::assertSame('ai', $draft['undoable']);
        self::assertStringContainsString('Kim called.', $this->ai->inputs[0]);
        self::assertSame($draft, $this->get($path));
    }

    public function testLogsTheUsageWithoutTheTexts(): void
    {
        $file = self::getContainer()->getParameter('kernel.logs_dir').'/ai.test.log';
        $offset = is_file($file) ? (int) filesize($file) : 0;
        $path = $this->create(['rawText' => 'Kim called.']);

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);

        clearstatcache();
        $log = (string) file_get_contents($file, offset: $offset);
        self::assertStringContainsString('"model":"fake","inputTokens":1,"outputTokens":1', $log);
        self::assertStringNotContainsString('Kim called.', $log);
        self::assertStringNotContainsString('Prepared', $log);
    }

    public function testKeepsTheTitleUnlessThereIsAnInstruction(): void
    {
        $path = $this->create(['title' => 'My title', 'rawText' => 'Kim called.']);

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => ' ']);
        self::assertSame('My title', $this->json()['title']);

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => 'Better title']);
        self::assertSame('Prepared title', $this->json()['title']);
        self::assertStringContainsString("<zusatzanweisung>\nBetter title\n", $this->ai->inputs[1]);
    }

    public function testDraftWithoutRawTextNeedsADescriptionOrAnInstruction(): void
    {
        $path = $this->create(['title' => 'Only a title']);

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);
        $this->assertProblem(422, 'nothing_to_prepare');
        self::assertSame([], $this->ai->inputs);

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => 'Describe a login page']);
        self::assertResponseIsSuccessful();

        $other = $this->create(['title' => 'With a description']);
        $this->sendToDraft('PATCH', $other, '', ['description' => 'A login page']);
        $this->sendToDraft('POST', $other, '/preparation', ['instruction' => '']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString("<beschreibung>\nA login page\n", $this->ai->inputs[1]);
    }

    public function testSubtaskSendsTheTitleOfItsParent(): void
    {
        $this->send('PUT', '/api/tickets/project/7001/entry');
        $path = $this->create(['parentId' => 7001]);

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => 'Payment by invoice']);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString("<hauptaufgabe>\nBuild the checkout\n", $this->ai->inputs[0]);
    }

    public function testUndoRestoresTheTextsBeforeTheLastRun(): void
    {
        $path = $this->create(['rawText' => 'Kim called.']);
        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);
        $first = $this->getTexts($this->json());
        $this->ai->answer = ['title' => 'Second', 'description' => 'Second', 'internalDescription' => '', 'feedback' => ''];
        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => 'Again']);

        $this->sendToDraft('DELETE', $path, '/preparation');

        self::assertResponseIsSuccessful();
        self::assertSame($first, $this->getTexts($this->json()));
        self::assertNull($this->json()['undoable']);

        $this->sendToDraft('DELETE', $path, '/preparation');
        $this->assertProblem(409, 'nothing_to_undo');
    }

    public function testUndoAfterAManualChangeNeedsAConfirmation(): void
    {
        $path = $this->create(['rawText' => 'Kim called.']);
        $this->sendToDraft('PATCH', $path, '', ['description' => 'Before the AI']);
        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);
        $this->sendToDraft('PATCH', $path, '', ['title' => 'By hand']);

        $this->sendToDraft('DELETE', $path, '/preparation');
        $this->assertProblem(409, 'changed_since_ai');
        self::assertSame('By hand', $this->get($path)['title']);

        $this->sendToDraft('DELETE', $path, '/preparation?discardChanges=1');
        self::assertResponseIsSuccessful();
        self::assertSame(['', 'Before the AI', '', ''], $this->getTexts($this->json()));
    }

    public function testUndoNeedsNoConfirmationIfNoTextWasChanged(): void
    {
        $path = $this->create(['rawText' => 'Kim called.']);
        $this->sendToDraft('PATCH', $path, '', ['description' => 'Before the AI']);
        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);
        $this->sendToDraft('PATCH', $path, '', ['title' => 'Prepared title', 'includeRawText' => true]);

        $this->sendToDraft('DELETE', $path, '/preparation');

        self::assertResponseIsSuccessful();
        self::assertSame('Before the AI', $this->json()['description']);
        self::assertTrue($this->json()['includeRawText']);
    }

    public function testAnswerNeverOverwritesAChangeMadeMeanwhile(): void
    {
        $path = $this->create(['rawText' => 'Kim called.']);
        $this->ai->meanwhile = fn () => $this->execute("UPDATE ticket_draft SET title = 'Second tab'");

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);

        $this->assertProblem(409, 'draft_changed');
        self::assertSame(['Second tab', 'Kim called.', '', ''], $this->getTexts($this->get($path)));
        self::assertNull($this->json()['undoable']);
    }

    public function testAnswerIsDiscardedIfTheTicketIsCreatedMeanwhile(): void
    {
        $path = $this->create(['rawText' => 'Kim called.']);
        $this->ai->meanwhile = fn () => $this->execute("UPDATE ticket_draft SET state = 'created', odoo_id = 1");

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);
        $this->assertProblem(409, 'draft_locked');
        self::assertSame('Kim called.', $this->get($path)['description']);

        // From now on the AI is not even asked.
        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);
        $this->assertProblem(409, 'draft_locked');
        self::assertCount(1, $this->ai->inputs);
    }

    public function testDraftDeletedMeanwhile(): void
    {
        $path = $this->create(['rawText' => 'Kim called.']);
        $this->ai->meanwhile = fn () => $this->execute('DELETE FROM ticket_draft');

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);

        $this->assertProblem(404, 'draft_not_found');
    }

    public function testSessionIsNotLockedWhileTheAiWorks(): void
    {
        $path = $this->create(['rawText' => 'Kim called.']);
        $isStarted = null;
        $this->ai->meanwhile = static function () use (&$isStarted): void {
            $isStarted = self::getContainer()->get(RequestStack::class)->getSession()->isStarted();
        };

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);

        self::assertResponseIsSuccessful();
        self::assertFalse($isStarted);
        // Still signed in.
        $this->get($path);
    }

    #[DataProvider('provideErrors')]
    public function testErrorKeepsTheDraft(AiException $exception, int $status, string $code): void
    {
        $path = $this->create(['rawText' => 'Kim called.']);
        $before = $this->get($path);
        $this->ai->exception = $exception;

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);

        $this->assertProblem($status, $code);
        self::assertStringNotContainsString('internals', (string) $this->client->getResponse()->getContent());
        self::assertSame($before, $this->get($path));
    }

    /**
     * @return iterable<string, array{AiException, int, string}>
     */
    public static function provideErrors(): iterable
    {
        yield 'no key' => [new AiConfigurationException('No key.'), 503, 'ai_not_configured'];
        yield 'timeout' => [new AiUnavailableException('Timeout.'), 503, 'ai_unavailable'];
        yield 'wrong key' => [new AiAccessDeniedException('Wrong key.'), 502, 'ai_access_denied'];
        yield 'refusal' => [new AiRefusedException('Refused.'), 502, 'ai_refused'];
        yield 'unusable answer' => [new AiAnswerException('Cut off.'), 502, 'ai_answer_invalid'];
        yield 'other error' => [new AiRequestException('internals'), 502, 'ai_error'];
    }

    public function testOnlyTheAuthorCanPrepare(): void
    {
        $path = $this->create(['rawText' => 'Kim called.']);
        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);
        $this->signIn('ben');

        $this->sendToDraft('POST', $path, '/preparation', ['instruction' => '']);
        $this->assertProblem(404, 'draft_not_found');
        $this->sendToDraft('DELETE', $path, '/preparation');
        $this->assertProblem(404, 'draft_not_found');
        self::assertCount(1, $this->ai->inputs);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return string the path of the draft
     */
    private function create(array $data): string
    {
        $this->send('POST', '/api/ticket-drafts', $data);
        self::assertResponseStatusCodeSame(201);

        return '/api/ticket-drafts/'.$this->json()['id'];
    }

    /**
     * @param array<mixed> $draft
     *
     * @return list<mixed>
     */
    private function getTexts(array $draft): array
    {
        return array_map(static fn (string $name): mixed => $draft[$name], self::TEXTS);
    }

    /**
     * Another request, past the entities this one has loaded.
     */
    private function execute(string $sql): void
    {
        self::getContainer()->get(Connection::class)->executeStatement($sql);
    }
}
