<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Exception\Ai\AiUnavailableException;
use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class TicketSuggestionTest extends ApiTestCase
{
    private const string TASK = '/api/tickets/project/7001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn('anna');
        $this->send('PUT', self::TASK.'/entry');
    }

    public function testRevisesTheTextsOfTheEditorWithoutStoringThem(): void
    {
        $this->suggest(['title' => 'Unsaved title']);

        self::assertResponseIsSuccessful();
        self::assertSame([
            'texts' => ['title' => 'Prepared title', 'description' => "## Ziel\nPrepared description", 'internalDescription' => 'Prepared internal description'],
            'feedback' => 'The deadline is missing.',
        ], $this->json());
        self::assertStringContainsString("<titel>\nUnsaved title\n</titel>", $this->ai->inputs[0]);
        self::assertStringContainsString("<anweisung>\nAdd the payment\n</anweisung>", $this->ai->inputs[0]);
        self::assertSame([], $this->odoo->records->writes);
        self::assertSame([], $this->get(self::TASK.'/revisions'));
    }

    public function testSendsTheConversationOnlyOnRequest(): void
    {
        $this->suggest();
        self::assertStringNotContainsString('<konversation>', $this->ai->inputs[0]);
        self::assertStringNotContainsString('Waiting for the bank.', $this->ai->inputs[0]);

        $this->suggest(['includeConversation' => true]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString("Interne Notiz, für den Kunden nicht sichtbar, Ben Example, 22.12.2026 10:00\n\nWaiting for the bank.", $this->ai->inputs[1]);
        self::assertStringContainsString("Nachricht, Kim Customer, 22.12.2026 09:00\n\nAny news?", $this->ai->inputs[1]);
    }

    public function testSubtaskSendsTheTitleOfItsParent(): void
    {
        $this->send('PUT', '/api/tickets/project/7010/entry');

        $this->suggest(path: '/api/tickets/project/7010');

        self::assertStringContainsString("<hauptaufgabe>\nBuild the checkout\n", $this->ai->inputs[0]);
    }

    public function testDescriptionMayStayEmpty(): void
    {
        $this->ai->answer = ['title' => 'Title', 'description' => '(leer)', 'internalDescription' => '', 'feedback' => ''];

        $this->suggest();

        self::assertResponseIsSuccessful();
        self::assertSame('', $this->json()['texts']['description']);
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
        yield 'no instruction' => [['instruction' => ' ']];
        yield 'text too long' => [['description' => str_repeat('a', 200_001)]];
    }

    public function testErrorsOfTheAi(): void
    {
        $this->ai->exception = new AiUnavailableException('The AI is overloaded.');
        $this->suggest();
        $this->assertProblem(503, 'ai_unavailable');

        $this->ai->exception = null;
        $this->ai->answer = ['title' => ''];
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
        $this->send('POST', $path.'/suggestion', [
            'instruction' => 'Add the payment', 'title' => 'Build the checkout', 'description' => 'Checkout', 'internalDescription' => '', ...$values,
        ]);
    }
}
