<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Exception\Ai\AiUnavailableException;
use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class TicketNoteSuggestionTest extends ApiTestCase
{
    private const string TASK = '/api/tickets/project/7001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn('anna');
        $this->send('PUT', self::TASK.'/entry');
    }

    public function testWordsTheNoteWithoutStoringIt(): void
    {
        $this->suggest(['files' => ['error.log']]);

        self::assertResponseIsSuccessful();
        self::assertSame(['text' => 'Worded note', 'contradiction' => '', 'feedback' => 'The deadline is missing.', 'stage' => null], $this->json());
        self::assertStringContainsString("<titel>\nBuild the checkout\n", $this->ai->inputs[0]);
        self::assertStringContainsString("<interne_beschreibung>\nSecret margin\n", $this->ai->inputs[0]);
        self::assertStringContainsString("<dateien>\n- error.log\n", $this->ai->inputs[0]);
        self::assertStringContainsString("<notiz>\nlog checked\n", $this->ai->inputs[0]);
        self::assertStringContainsString("<anweisung>\n(leer)\n", $this->ai->inputs[0]);
        self::assertSame([], $this->get(self::TASK.'/notes'));
    }

    public function testSendsTheConversationWithoutTheNoteThatIsChanged(): void
    {
        $this->suggest();
        self::assertStringContainsString('Waiting for the bank.', $this->ai->inputs[0]);

        $this->suggest(['message' => 501]);
        self::assertStringNotContainsString('Waiting for the bank.', $this->ai->inputs[1]);
        self::assertStringContainsString('Any news?', $this->ai->inputs[1]);
    }

    public function testNamesAContradiction(): void
    {
        $this->ai->answer['contradiction'] = 'The bank has not answered yet.';

        $this->suggest();

        self::assertResponseIsSuccessful();
        self::assertSame(['text' => 'Worded note', 'contradiction' => 'The bank has not answered yet.', 'feedback' => 'The deadline is missing.', 'stage' => null], $this->json());
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('provideInvalidRequests')]
    public function testRequestIsChecked(array $values): void
    {
        $this->suggest($values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->ai->inputs);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidRequests(): iterable
    {
        yield 'no text' => [['text' => ' ']];
        yield 'file name too long' => [['files' => [str_repeat('a', 256)]]];
    }

    public function testErrorsOfTheAi(): void
    {
        $this->ai->exception = new AiUnavailableException('The AI is overloaded.');
        $this->suggest();
        $this->assertProblem(503, 'ai_unavailable');

        $this->ai->exception = null;
        $this->ai->answer = ['note' => ' ', 'contradiction' => '', 'feedback' => ''];
        $this->suggest();
        $this->assertProblem(502, 'ai_answer_invalid');
    }

    public function testOnlyActiveTicketsOfTheList(): void
    {
        $this->suggest(path: '/api/tickets/helpdesk/100');
        $this->assertProblem(404, 'ticket_not_in_list');

        $this->send('PATCH', self::TASK.'/entry', ['archived' => true]);
        $this->suggest();
        $this->assertProblem(409, 'ticket_archived');
        self::assertSame([], $this->ai->inputs);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function suggest(array $values = [], string $path = self::TASK): void
    {
        $this->send('POST', $path.'/notes/suggestion', ['text' => 'log checked', ...$values]);
    }
}
