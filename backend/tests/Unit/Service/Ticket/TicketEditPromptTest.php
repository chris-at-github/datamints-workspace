<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Dto\Ticket\SuggestionRequest;
use App\Dto\Ticket\TicketMessage;
use App\Service\Ticket\Markdown\OdooHtmlNormalizer;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use App\Service\Ticket\TicketEditPrompt;
use App\Service\Ticket\TicketTextFormat;
use PHPUnit\Framework\TestCase;

final class TicketEditPromptTest extends TestCase
{
    private TicketEditPrompt $prompt;

    protected function setUp(): void
    {
        $this->prompt = new TicketEditPrompt(\dirname(__DIR__, 4).'/prompts/ticket-edit.md', new OdooMarkdownReader(new OdooHtmlNormalizer(), new OdooHtmlWriter()));
    }

    public function testInstructionsNameEveryPartOfTheInputAndTheAnswer(): void
    {
        $instructions = $this->prompt->getInstructions();

        foreach (['hauptaufgabe', 'konversation', 'titel', 'beschreibung', 'interne_beschreibung', 'anweisung'] as $part) {
            self::assertStringContainsString('<'.$part.'>', $instructions);
        }

        foreach (TicketTextFormat::SCHEMA['required'] as $field) {
            self::assertStringContainsString('`'.$field.'`', $instructions);
        }
    }

    public function testSendsOnlyTheTextsByDefault(): void
    {
        self::assertSame(<<<'INPUT'
            <titel>
            Login
            </titel>

            <beschreibung>
            Text
            </beschreibung>

            <interne_beschreibung>
            (leer)
            </interne_beschreibung>

            <anweisung>
            Shorter
            </anweisung>
            INPUT, $this->prompt->createInput($this->createRequest(), null, null));
    }

    public function testMarksInternalNotes(): void
    {
        $input = $this->prompt->createInput($this->createRequest(), 'Shop', [
            $this->createMessage('<p>Margin is <b>low</b></p>', true),
            $this->createMessage('', false),
            $this->createMessage('<p>Any news?</p>', false),
        ]);

        self::assertStringStartsWith(<<<'INPUT'
            <hauptaufgabe>
            Shop
            </hauptaufgabe>

            <konversation>
            ### Interne Notiz, für den Kunden nicht sichtbar, Kim, 22.12.2026 09:00

            Margin is **low**

            ### Nachricht, Kim, 22.12.2026 09:00

            Any news?
            </konversation>
            INPUT, $input);
    }

    public function testLeavesOutTheOldestMessagesOfALongConversation(): void
    {
        $input = $this->prompt->createInput($this->createRequest(), null, [
            $this->createMessage('<p>Latest</p>', false),
            $this->createMessage('<p>'.str_repeat('a', TicketEditPrompt::MAX_CONVERSATION_LENGTH).'</p>', false),
            $this->createMessage('<p>Oldest</p>', false),
        ]);

        self::assertStringContainsString('Latest', $input);
        self::assertStringNotContainsString('Oldest', $input);
        self::assertLessThan(TicketEditPrompt::MAX_CONVERSATION_LENGTH + 500, mb_strlen($input));
    }

    private function createRequest(): SuggestionRequest
    {
        return new SuggestionRequest('Shorter', 'Login', 'Text', '');
    }

    private function createMessage(string $html, bool $internal): TicketMessage
    {
        return new TicketMessage(1, new \DateTimeImmutable('2026-12-22 09:00'), 'Kim', $internal, $html, []);
    }
}
