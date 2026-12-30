<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Service\Ticket\Markdown\OdooHtmlNormalizer;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OdooMarkdownReaderTest extends TestCase
{
    private OdooHtmlWriter $writer;
    private OdooMarkdownReader $reader;

    protected function setUp(): void
    {
        $this->writer = new OdooHtmlWriter();
        $this->reader = new OdooMarkdownReader(new OdooHtmlNormalizer(), $this->writer);
    }

    #[DataProvider('provideMarkdown')]
    public function testReadsWhatTheWriterWrites(string $markdown): void
    {
        self::assertSame($markdown, $this->reader->toMarkdown($this->writer->fromMarkdown($markdown)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideMarkdown(): iterable
    {
        yield 'empty' => [''];
        yield 'heading and text' => ["## Goal\n\nMake it **fast** and *nice*, ~~old~~, `a_b`."];
        yield 'line break' => ["First\nSecond\n\nThird"];
        yield 'checklist' => ["- [ ] Open\n- [x] Done"];
        yield 'nested checklist' => ["- [x] Parent\n    - [ ] Child\n        - [ ] Deep\n- [ ] Next"];
        yield 'checklist with a plain nested list' => ["- [ ] Task\n    1. One\n    2. Two"];
        yield 'numbered list with a start' => ["3. Three\n4. Four"];
        yield 'quote' => ["> First\n> Second"];
        yield 'code' => ["```\n<b>a_b</b> &amp;\n\n\n  *c*\n```"];
        yield 'links' => ["[Shop](https://example.com/?a=1&b=2)\n\nhttps://example.com/a_b"];
        yield 'image' => ['![Screen](https://example.com/web/image/5?access_token=1)'];
        yield 'table' => ["| A | B |\n|---|---|\n| 1 | **2** |\n| a\\|b |  |"];
        yield 'HTML as text' => ['A <b>tag</b> & more, 3 < 4 > 2, snake_case_name'];
        yield 'entity as text' => ['Write &amp;amp; here'];
        yield 'characters of Markdown' => ["\\# 1 \\* 2\n\\- x\n12\\. May"];
        yield 'umlauts' => ['Größe, „Straße“ und 5 €'];
    }

    #[DataProvider('provideHtml')]
    public function testReadsHtmlOfTheEditorAndOfEmails(string $html, string $expected): void
    {
        self::assertSame($expected, $this->reader->toMarkdown($html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideHtml(): iterable
    {
        yield 'emptied field' => ['<p><br></p>', ''];
        yield 'paragraphs in items' => ['<ul><li><p>One</p></li><li><p>A</p><p>B</p></li></ul>', "- One\n- A\n    B"];
        yield 'nested list in an item of its own' => ['<ul><li><p>One</p></li><li class="oe-nested"><ul><li>Two</li></ul></li><li>Three</li></ul>', "- One\n    - Two\n- Three"];
        yield 'nested checklist in an item of its own' => [
            '<ul class="o_checklist"><li class="o_checked">One</li><li class="oe-nested"><ul class="o_checklist"><li>Two</li></ul></li></ul>',
            "- [x] One\n    - [ ] Two",
        ];
        yield 'nested list without an item before' => ['<ul><li class="oe-nested"><ul><li>Two</li></ul></li></ul>', '- - Two'];
        yield 'styles instead of elements' => ['<p><span style="font-weight: bold;">Bold</span> <font style="font-style: italic">it</font> <s>old</s></p>', '**Bold** *it* ~~old~~'];
        yield 'lines of an email' => ['<div>Hello</div><div><br></div><div>Bye</div><script>alert(1)</script><style>p{}</style>', "Hello\n\nBye"];
        yield 'table without a header' => [
            '<table><tbody><tr><td><p>1</p></td><td><p><br></p></td></tr><tr><td><p>a</p><p>b</p></td><td><ul><li>x</li><li>y</li></ul></td></tr></tbody></table>',
            "| 1 |  |\n|---|---|\n| a b | x y |",
        ];
        yield 'line break in a cell' => ['<table><tr><th>A</th></tr><tr><td>x<br>y</td></tr></table>', "| A |\n|---|\n| x y |"];
        yield 'link without an address' => ['<p><a>Click</a></p>', 'Click'];
    }
}
