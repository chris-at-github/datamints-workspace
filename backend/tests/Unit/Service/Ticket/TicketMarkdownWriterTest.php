<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Dto\Ticket\RelatedTicket;
use App\Dto\Ticket\TicketConversation;
use App\Dto\Ticket\TicketDetails;
use App\Dto\Ticket\TicketMessage;
use App\Dto\Ticket\TicketText;
use App\Dto\Ticket\TicketTexts;
use App\Enum\FormattingLoss;
use App\Enum\TicketType;
use App\Service\Ticket\Markdown\ClaudeTextCleaner;
use App\Service\Ticket\Markdown\OdooHtmlNormalizer;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use App\Service\Ticket\Markdown\TicketMarkdownWriter;
use PHPUnit\Framework\TestCase;

final class TicketMarkdownWriterTest extends TestCase
{
    private TicketMarkdownWriter $writer;

    protected function setUp(): void
    {
        $this->writer = new TicketMarkdownWriter(new OdooMarkdownReader(new OdooHtmlNormalizer(), new OdooHtmlWriter()), new ClaudeTextCleaner());
    }

    public function testNamesWhatIsMissing(): void
    {
        $text = $this->writer->writeTicket(
            new TicketDetails(TicketType::Project, 5, '5', 'Subtask', '', '', 'https://odoo.test', new RelatedTicket(4, '4', 'Parent', null), [], true, false, true, false, null),
            new TicketTexts(new TicketText('Subtask', '', []), new TicketText(null, '', []), new TicketText('', '', [])),
            [],
            new TicketConversation([], [], false),
        );

        self::assertStringContainsString("- Stage: none\n- Project: none\n- Parent task: 4 Parent\n", $text);
        self::assertStringContainsString("(visible to the customer)\n\nToo long to be shown.", $text);
        self::assertStringContainsString("(only for the team)\n\nEmpty.", $text);
        self::assertStringNotContainsString('## Subtasks', $text);
        self::assertStringEndsWith('No messages.', $text);
    }

    public function testWarnsAboutFormattingAChangeWouldLose(): void
    {
        $text = $this->writer->writeTicket(
            new TicketDetails(TicketType::Helpdesk, 5, '9', 'Ticket', 'New', 'Support', 'https://odoo.test', null, [], true, false, true, false, null),
            new TicketTexts(new TicketText('Ticket', '', []), new TicketText('Red text', '', [FormattingLoss::Color, FormattingLoss::FontSize]), new TicketText('', '', [])),
            [],
            new TicketConversation([], [], false),
        );

        self::assertStringContainsString("Red text\n\n(Formatting that Markdown cannot show, a change of the text would lose it: color, font size.)", $text);
    }

    public function testCutsASingleMessageThatIsTooLong(): void
    {
        $text = $this->writer->writeMessages([$this->createMessage(2, str_repeat('a', 60_000)), $this->createMessage(1, 'Old')]);

        self::assertStringContainsString('(This message is longer, the rest is only in Odoo.)', $text);
        self::assertStringEndsWith('1 older messages are left out. Read them with read_ticket_messages, before message 2.', $text);
        self::assertLessThan(51_000, mb_strlen($text));
    }

    public function testPaddingPushesOutNoText(): void
    {
        $padding = str_repeat("\u{034F} \u{200B} ", 20_000);

        self::assertStringEndsWith(
            "UTC\n\nNew text\n\n### Message 1, visible to the customer, Kim, 2027-01-01 11:00 UTC\n\nOld",
            $this->writer->writeMessages([$this->createMessage(3, 'New '.$padding.'text'), $this->createMessage(2, $padding), $this->createMessage(1, 'Old')]),
        );
    }

    public function testLeavesOutMessagesWithoutContent(): void
    {
        self::assertStringEndsWith("\n\nNo messages.", $this->writer->writeMessages([$this->createMessage(1, '')]));
    }

    private function createMessage(int $id, string $text): TicketMessage
    {
        return new TicketMessage($id, new \DateTimeImmutable('2027-01-01 12:00:00'), 'Kim', false, '<p>'.$text.'</p>', []);
    }
}
