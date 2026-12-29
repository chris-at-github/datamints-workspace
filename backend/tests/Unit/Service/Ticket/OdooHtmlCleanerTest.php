<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Service\Ticket\OdooHtmlCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OdooHtmlCleanerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideHtml(): iterable
    {
        yield 'text formatting' => ['<p>One <strong>two</strong></p>', '<p>One <strong>two</strong></p>'];
        yield 'script' => ['<p>Text</p><script>alert(1)</script>', '<p>Text</p>'];
        yield 'style' => ['<style>body{display:none}</style><p style="color:red">Text</p>', '<p>Text</p>'];
        yield 'event handler' => ['<p onclick="steal()">Text</p>', '<p>Text</p>'];
        yield 'image' => ['<p>Text<img src="https://tracker.test/x.png" onerror="alert(1)"></p>', '<p>Text</p>'];
        yield 'frame and form' => ['<iframe src="https://evil.test"></iframe><form action="https://evil.test">Text<button>Go</button></form>', 'Text'];
        yield 'unknown element keeps its text' => ['<p><font color="red">Red</font> <span class="x">text</span></p>', '<p>Red text</p>'];
        yield 'foreign classes' => ['<ul class="o_checklist page"><li class="o_checked modal">Done</li><li class="modal">Open</li></ul>', '<ul class="o_checklist"><li class="o_checked">Done</li><li>Open</li></ul>'];
        yield 'table' => ['<table class="table"><tbody><tr><td colspan="2" width="10">Cell</td></tr></tbody></table>', '<table><tbody><tr><td colspan="2">Cell</td></tr></tbody></table>'];
        yield 'emptied field' => ['<p><br></p>', ''];
        yield 'only a blank' => ['<p>&nbsp;</p>', ''];
        yield 'nothing' => ['', ''];
    }

    #[DataProvider('provideHtml')]
    public function testKeepsOnlySafeContent(string $html, string $expected): void
    {
        self::assertSame($expected, new OdooHtmlCleaner()->clean($html));
    }

    public function testLinksOpenInANewTabWithoutAccessToThePage(): void
    {
        $clean = new OdooHtmlCleaner()->clean('<a href="https://example.com" target="_top">Link</a>');

        self::assertStringContainsString('href="https://example.com"', $clean);
        self::assertStringContainsString('target="_blank"', $clean);
        self::assertStringContainsString('rel="noopener noreferrer"', $clean);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnsafeLinks(): iterable
    {
        yield 'script' => ['javascript:alert(1)'];
        yield 'obfuscated script' => ["java\nscript:alert(1)"];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        // Would lead to our own application instead of Odoo.
        yield 'relative' => ['/web/content/1'];
    }

    #[DataProvider('provideUnsafeLinks')]
    public function testUnsafeLinksLoseTheirTarget(string $url): void
    {
        $clean = new OdooHtmlCleaner()->clean(\sprintf('<a href="%s">Link</a>', htmlspecialchars($url)));

        self::assertStringContainsString('Link', $clean);
        self::assertStringNotContainsString('href', $clean);
    }

    public function testLongEmailsAreNotCut(): void
    {
        $html = '<p>'.str_repeat('Long text. ', 10_000).'End</p>';

        self::assertStringEndsWith('End</p>', new OdooHtmlCleaner()->clean($html));
    }
}
