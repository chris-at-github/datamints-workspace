<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Dto\Ticket\SuggestionRequest;
use App\Dto\Ticket\TicketMessage;
use App\Dto\Ticket\TicketText;
use App\Dto\Ticket\TicketTexts;
use App\Enum\TicketField;
use App\Service\Ticket\ConversationWriter;
use App\Service\Ticket\Markdown\OdooHtmlNormalizer;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use App\Service\Ticket\PromptReader;
use App\Service\Ticket\TicketEditPrompt;
use PHPUnit\Framework\TestCase;

final class TicketEditPromptTest extends TestCase
{
    private TicketEditPrompt $prompt;

    private ConversationWriter $conversationWriter;

    protected function setUp(): void
    {
        $this->conversationWriter = new ConversationWriter(new OdooMarkdownReader(new OdooHtmlNormalizer(), new OdooHtmlWriter()));
        $this->prompt = new TicketEditPrompt(new PromptReader(\dirname(__DIR__, 4).'/prompts'), $this->conversationWriter);
    }

    public function testInstructionsNameEveryPartOfTheInputAndTheAnswer(): void
    {
        $instructions = $this->prompt->getInstructions();
        preg_match_all('~^<(\w+)>$~m', $this->createInput('Shop', []), $matches);

        self::assertCount(8, $matches[1]);

        foreach ($matches[1] as $part) {
            self::assertStringContainsString('<'.$part.'>', $instructions);
        }

        foreach (TicketEditPrompt::SCHEMA['required'] as $field) {
            self::assertStringContainsString('`'.$field.'`', $instructions);
        }
    }

    public function testMarksInternalNotes(): void
    {
        $input = $this->createInput('Shop', [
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
        $messages = [
            $this->createMessage('<p>Latest</p>', false),
            $this->createMessage('<p>'.str_repeat('a', ConversationWriter::MAX_LENGTH).'</p>', false),
            $this->createMessage('<p>Oldest</p>', false),
        ];
        $input = $this->createInput(null, $messages);

        self::assertStringContainsString('Latest', $input);
        self::assertStringNotContainsString('Oldest', $input);
        self::assertLessThan(ConversationWriter::MAX_LENGTH + 500, mb_strlen($input));
        self::assertTrue($this->conversationWriter->isTooLong($messages));
        self::assertFalse($this->conversationWriter->isTooLong([$messages[0]]));
    }

    /**
     * @param list<TicketMessage> $messages
     */
    private function createInput(?string $parentTitle, array $messages): string
    {
        $ticket = new TicketTexts(new TicketText('Login', '1', []), new TicketText('Text', '2', []), new TicketText('', '3', []));

        return $this->prompt->createInput(new SuggestionRequest(TicketField::Description, 'New'), $ticket, $parentTitle, $messages);
    }

    private function createMessage(string $html, bool $internal): TicketMessage
    {
        return new TicketMessage(1, new \DateTimeImmutable('2026-12-22 09:00'), 'Kim', $internal, $html, []);
    }
}
