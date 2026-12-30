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

    public function testWorksTheTextIntoTheDescriptionWithoutStoringIt(): void
    {
        $current = $this->get(self::TASK.'/texts');

        $this->suggest();

        self::assertResponseIsSuccessful();
        self::assertSame([
            // Without an instruction the title stays, whatever the AI answers.
            'title' => 'Build the checkout', 'text' => 'Revised text', 'base' => $current, 'contradiction' => '', 'feedback' => 'The deadline is missing.',
        ], $this->json());
        self::assertStringContainsString("<ziel>\nbeschreibung\n</ziel>", $this->ai->inputs[0]);
        self::assertStringContainsString("<neuer_text>\nAdd the payment\n</neuer_text>", $this->ai->inputs[0]);
        self::assertStringContainsString("<interne_beschreibung>\nSecret margin\n", $this->ai->inputs[0]);
        self::assertSame([], $this->odoo->records->writes);
        self::assertSame([], $this->get(self::TASK.'/revisions'));
    }

    public function testInstructionAloneIsEnoughAndMayChangeTheTitle(): void
    {
        $this->suggest(['field' => 'internalDescription', 'text' => '', 'instruction' => 'Rename it']);

        self::assertResponseIsSuccessful();
        self::assertSame('Prepared title', $this->json()['title']);
        self::assertStringContainsString("<ziel>\ninterne_beschreibung\n</ziel>", $this->ai->inputs[0]);
    }

    public function testNamesAContradiction(): void
    {
        $this->ai->answer['contradiction'] = 'The customer wants no payment.';

        $this->suggest();

        self::assertSame('The customer wants no payment.', $this->json()['contradiction']);
        self::assertSame('Revised text', $this->json()['text']);
    }

    public function testSendsTheConversationWithMarkedInternalNotes(): void
    {
        $this->suggest();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString("Interne Notiz, für den Kunden nicht sichtbar, Ben Example, 22.12.2026 10:00\n\nWaiting for the bank.", $this->ai->inputs[0]);
        self::assertStringContainsString("Nachricht, Kim Customer, 22.12.2026 09:00\n\nAny news?", $this->ai->inputs[0]);
    }

    public function testTooLongDescriptionIsNotSent(): void
    {
        foreach ($this->odoo->records->models['project.task'] as $index => $record) {
            if (7001 === $record['id']) {
                $this->odoo->records->models['project.task'][$index]['description'] = '<p>'.str_repeat('a', 200_001).'</p>';
            }
        }

        $this->suggest();
        $this->assertProblem(422, 'text_too_long');
        self::assertSame([], $this->ai->inputs);

        $this->suggest(['field' => 'internalDescription']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('(zu lang, nicht enthalten)', $this->ai->inputs[0]);
    }

    public function testSubtaskSendsTheTitleOfItsParent(): void
    {
        $this->send('PUT', '/api/tickets/project/7010/entry');

        $this->suggest(path: '/api/tickets/project/7010');

        self::assertStringContainsString("<hauptaufgabe>\nBuild the checkout\n", $this->ai->inputs[0]);
    }

    public function testOnlyAnInstructionMayEmptyTheDescription(): void
    {
        $this->ai->answer['text'] = '(leer)';

        $this->suggest();
        $this->assertProblem(502, 'ai_answer_invalid');

        $this->suggest(['instruction' => 'Remove everything']);
        self::assertResponseIsSuccessful();
        self::assertSame('', $this->json()['text']);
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
        yield 'neither text nor instruction' => [['text' => ' ']];
        yield 'text too long' => [['text' => str_repeat('a', 200_001)]];
        yield 'title' => [['field' => 'title']];
        yield 'unknown field' => [['field' => 'stage']];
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
        $this->send('POST', $path.'/suggestion', ['field' => 'description', 'text' => 'Add the payment', ...$values]);
    }
}
