<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Enum\FormattingLoss;
use App\Service\Ticket\Markdown\FormattingLossDetector;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormattingLossDetectorTest extends TestCase
{
    /**
     * @param list<FormattingLoss> $expected
     */
    #[DataProvider('provideHtml')]
    public function testNamesWhatMarkdownCannotKeep(string $html, array $expected): void
    {
        self::assertSame($expected, new FormattingLossDetector()->detect($html));
    }

    /**
     * @return iterable<string, array{string, list<FormattingLoss>}>
     */
    public static function provideHtml(): iterable
    {
        yield 'empty' => ['', []];
        yield 'text' => ['<h2>A</h2><p data-oe-version="2.0">B <b>c</b> <i>d</i> <s>e</s></p><blockquote>f</blockquote><pre>g</pre><hr>', []];
        yield 'color' => ['<p style="color: red">A</p>', [FormattingLoss::Color]];
        yield 'color of the font element' => ['<font color="#ff0000">A</font>', [FormattingLoss::Color]];
        yield 'color of a class' => ['<font class="text-o-color-1">A</font>', [FormattingLoss::Color]];
        yield 'highlighted' => ['<span style="background-color: rgb(255, 255, 0);">A</span>', [FormattingLoss::Color]];
        yield 'default colors of an email' => ['<span style="color: #000000; background: white; margin: 0; font-family: Calibri">A</span>', []];
        yield 'font size' => ['<span style="font-size: 18px">A</span>', [FormattingLoss::FontSize]];
        yield 'font size of a class' => ['<span class="display-1-fs">A</span>', [FormattingLoss::FontSize]];
        yield 'alignment' => ['<p style="text-align: center">A</p>', [FormattingLoss::Alignment]];
        yield 'default alignment' => ['<p style="text-align: left">A</p>', []];
        yield 'underline' => ['<p><u>A</u></p>', [FormattingLoss::Underline]];
        yield 'underlined link' => ['<a href="https://example.com"><span style="text-decoration: underline">A</span></a>', []];
        yield 'script' => ['<p>H<sub>2</sub>O</p>', [FormattingLoss::Script]];
        yield 'plain image' => ['<img src="/web/image/5" class="img-fluid">', []];
        yield 'image with a size' => ['<img src="/web/image/5" style="width: 50%">', [FormattingLoss::ImageLayout]];
        yield 'simple table' => ['<table><thead><tr><th><p>A</p></th></tr></thead><tbody><tr><td><p>1</p></td></tr><tr><td><p><br></p></td></tr></tbody></table>', []];
        yield 'table without a header' => ['<table><tr><td>A</td></tr></table>', [FormattingLoss::Table]];
        yield 'list in a cell' => ['<table><tr><th>A</th></tr><tr><td><ul><li>1</li></ul></td></tr></table>', [FormattingLoss::Table]];
        yield 'merged cells' => ['<table><tr><th>A</th><th>B</th></tr><tr><td colspan="2">1</td></tr></table>', [FormattingLoss::Table]];
        yield 'nested table' => ['<table><tr><th>A</th></tr><tr><td><table><tr><th>1</th></tr></table></td></tr></table>', [FormattingLoss::Table]];
        yield 'video' => ['<iframe src="https://example.com"></iframe>', [FormattingLoss::Other]];
        yield 'block of the editor' => ['<div data-embedded="toggleBlock">A</div>', [FormattingLoss::Other]];
        yield 'button' => ['<a class="btn btn-primary" href="https://example.com">A</a>', [FormattingLoss::Other]];
        yield 'several in a fixed order' => ['<video></video><u>A</u><p style="font-size: 20px; color: red">B</p>', [FormattingLoss::Color, FormattingLoss::FontSize, FormattingLoss::Underline, FormattingLoss::Other]];
    }

    public function testOwnTextsLoseNothing(): void
    {
        $html = new OdooHtmlWriter()->fromMarkdown("## A\n\n**b** *c* ~~d~~ `e`\nf\n\n- [x] g\n  - [ ] h\n\n1. i\n\n| j | k |\n|---|---|\n| l |  |\n\n> m\n\n```php\nn\n```\n\n![o](https://example.com/p.png) https://example.com\n\n---");

        self::assertSame([], new FormattingLossDetector()->detect($html));
    }
}
