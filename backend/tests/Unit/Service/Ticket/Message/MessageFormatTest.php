<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket\Message;

use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\Message\MessageFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessageFormatTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideTexts')]
    public function testNamesWhatIsNotAllowed(string $markdown, array $expected): void
    {
        self::assertSame($expected, new MessageFormat(new OdooHtmlWriter())->findForbidden($markdown));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideTexts(): iterable
    {
        yield 'allowed' => ["Hallo Kim,\n\n**neu** und *wichtig*:\n\n- [Seite](https://example.com)\n- https://example.com\n\n1. Eins\n\nViele Grüße\\\nAnna", []];
        yield 'heading' => ['## Title', ['headings']];
        yield 'table' => ["| A |\n| --- |\n| 1 |", ['tables']];
        yield 'code' => ['Run `ls`', ['code']];
        yield 'code block' => ["```\nls\n```", ['code']];
        yield 'quote' => ['> Quote', ['quotes']];
        yield 'image' => ['![Alt](https://example.com/a.png)', ['images']];
        yield 'checklist' => ['- [ ] Task', ['checklists']];
        yield 'line' => ["Text\n\n---", ['lines']];
        yield 'strikethrough' => ['~~old~~', ['strikethrough']];
        yield 'HTML' => ['Text <b>bold</b>', ['HTML']];
        yield 'each only once' => ["# A\n\n# B\n\n`c`", ['headings', 'code']];
    }
}
