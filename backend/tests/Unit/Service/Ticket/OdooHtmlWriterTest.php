<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Service\Ticket\Markdown\OdooHtmlWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OdooHtmlWriterTest extends TestCase
{
    #[DataProvider('provideMarkdown')]
    public function testWritesHtmlOfTheOdooEditor(string $markdown, string $expected): void
    {
        self::assertSame($expected, preg_replace('/\n\s*/', '', new OdooHtmlWriter()->fromMarkdown($markdown)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMarkdown(): iterable
    {
        yield 'empty' => ["  \n", ''];
        yield 'heading and text' => ["## Goal\n\nMake it **fast**.", '<h2>Goal</h2><p>Make it <strong>fast</strong>.</p>'];
        yield 'line break' => ["First\nSecond", '<p>First<br>Second</p>'];
        yield 'checklist' => ["- [ ] Open\n- [x] Done", '<ul class="o_checklist"><li>Open</li><li class="o_checked">Done</li></ul>'];
        yield 'nested checklist' => [
            "- [x] Parent\n  - [ ] Child",
            '<ul class="o_checklist"><li class="o_checked o_checked_has_nested_list"><div>Parent</div><ul class="o_checklist"><li>Child</li></ul></li></ul>',
        ];
        yield 'checklist with a plain nested list' => ["- [ ] Task\n  1. One\n  2. Two", '<ul class="o_checklist"><li><div>Task</div><ol><li>One</li><li>Two</li></ol></li></ul>'];
        yield 'loose list' => ["- One\n\n- Two\n\n  More", '<ul><li>One</li><li>Two<br>More</li></ul>'];
        yield 'numbered list with a start' => ["3. Three\n4. Four", '<ol start="3"><li>Three</li><li>Four</li></ol>'];
        yield 'link' => ['[Shop](https://example.com/?a=1&b=2)', '<p><a href="https://example.com/?a=1&amp;b=2">Shop</a></p>'];
        yield 'address without markup' => ['https://example.com', '<p><a href="https://example.com">https://example.com</a></p>'];
        yield 'unsafe link' => ['[Click](javascript:alert(1))', '<p><a>Click</a></p>'];
        yield 'HTML' => ['A <b>tag</b>', '<p>A &lt;b&gt;tag&lt;/b&gt;</p>'];
        yield 'table' => [
            "| A | B |\n| --- | --- |\n| 1 | 2 |",
            '<table class="table table-bordered o_table"><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1</td><td>2</td></tr></tbody></table>',
        ];
    }

    #[DataProvider('provideRawTexts')]
    public function testKeepsTheRawTextAsText(string $rawText, string $expected): void
    {
        self::assertSame('<h2>Anforderung durch Kunden</h2>'.$expected, new OdooHtmlWriter()->fromRawText($rawText));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRawTexts(): iterable
    {
        yield 'Markdown characters' => ['# 1 * 2 * 3', '<p># 1 * 2 * 3</p>'];
        yield 'HTML and quotes' => ['<script>"Größe"</script>', '<p>&lt;script&gt;&quot;Größe&quot;&lt;/script&gt;</p>'];
        yield 'lines and gaps of an email' => ["Hello,\r\n  please call.\r\n\r\n \r\n\r\nKim\n", '<p>Hello,<br>please call.</p><p>Kim</p>'];
    }
}
