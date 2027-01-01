<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Dto\Ticket\TicketDraftChange;
use App\Entity\TicketDraft;
use App\Entity\User;
use App\Exception\Ai\AiAnswerException;
use App\Service\Ticket\PromptReader;
use App\Service\Ticket\TicketDraftPrompt;
use App\Service\Ticket\TicketTextFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TicketDraftPromptTest extends TestCase
{
    private const array ANSWER = ['title' => 'Login', 'description' => 'Text', 'internalDescription' => '', 'feedback' => ''];

    private TicketDraftPrompt $prompt;

    protected function setUp(): void
    {
        $this->prompt = new TicketDraftPrompt(new PromptReader(\dirname(__DIR__, 4).'/prompts'));
    }

    public function testInstructionsNameEveryPartOfTheInputAndTheAnswer(): void
    {
        $instructions = $this->prompt->getInstructions();

        foreach (['rohtext', 'hauptaufgabe', 'titel', 'beschreibung', 'interne_beschreibung', 'zusatzanweisung'] as $part) {
            self::assertStringContainsString('<'.$part.'>', $instructions);
        }

        foreach (TicketTextFormat::SCHEMA['required'] as $field) {
            self::assertStringContainsString('`'.$field.'`', $instructions);
        }
    }

    public function testUnchangedCopyOfTheRawTextCountsAsEmpty(): void
    {
        $input = $this->prompt->createInput($this->createDraft('Kim called.'), '');

        self::assertSame(<<<'INPUT'
            <rohtext>
            Kim called.
            </rohtext>

            <titel>
            (leer)
            </titel>

            <beschreibung>
            (leer)
            </beschreibung>

            <interne_beschreibung>
            (leer)
            </interne_beschreibung>

            <zusatzanweisung>
            (leer)
            </zusatzanweisung>
            INPUT, $input);
    }

    public function testSendsCurrentTextsAndInstruction(): void
    {
        $draft = $this->createDraft('Kim called.');
        $draft->change(new TicketDraftChange('Login', 'Changed 100 %s', 'Internal'), null, new \DateTimeImmutable());

        $input = $this->prompt->createInput($draft, 'Shorter');

        self::assertStringContainsString("<titel>\nLogin\n</titel>", $input);
        self::assertStringContainsString("<beschreibung>\nChanged 100 %s\n</beschreibung>", $input);
        self::assertStringContainsString("<interne_beschreibung>\nInternal\n</interne_beschreibung>", $input);
        self::assertStringContainsString("<zusatzanweisung>\nShorter\n</zusatzanweisung>", $input);
    }

    public function testReadsAnswer(): void
    {
        $prepared = $this->prompt->readAnswer([...self::ANSWER, 'title' => ' Login ', 'internalDescription' => '(leer)', 'feedback' => 'Unclear']);

        self::assertSame('Login', $prepared->texts->title);
        self::assertSame('Text', $prepared->texts->description);
        self::assertSame('', $prepared->texts->internalDescription);
        self::assertSame('Unclear', $prepared->feedback);
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[DataProvider('provideUnusableAnswers')]
    public function testRefusesUnusableAnswer(array $answer): void
    {
        $this->expectException(AiAnswerException::class);

        $this->prompt->readAnswer($answer);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideUnusableAnswers(): iterable
    {
        yield 'field missing' => [['title' => 'Login', 'description' => 'Text']];
        yield 'wrong type' => [[...self::ANSWER, 'feedback' => ['Unclear']]];
        yield 'no title' => [[...self::ANSWER, 'title' => ' ']];
        yield 'no description' => [[...self::ANSWER, 'description' => '']];
        yield 'title too long' => [[...self::ANSWER, 'title' => str_repeat('a', 501)]];
    }

    private function createDraft(string $rawText): TicketDraft
    {
        return new TicketDraft(new User(7, 'Anna'), '', $rawText, null, new \DateTimeImmutable());
    }
}
