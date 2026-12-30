<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Service\Ticket\Markdown\ClaudeTextCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClaudeTextCleanerTest extends TestCase
{
    #[DataProvider('provideLinks')]
    #[DataProvider('providePadding')]
    #[DataProvider('provideUnchangedTexts')]
    public function testCleans(string $text, string $expected): void
    {
        self::assertSame($expected, new ClaudeTextCleaner()->clean($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideLinks(): iterable
    {
        yield 'image' => ['![Screen](/web/image/12-abc/image.png?access_token=fake-1)', '![Screen](/web/image/12-abc/image.png)'];
        yield 'relative image' => ['![](web/image/12?access_token=fake-1)', '![](web/image/12)'];
        yield 'unsubscribe link' => ['[Leave](https://odoo.test/mail/unfollow?model=project.task&res_id=1&token=fake-1)', '[Leave](https://odoo.test/mail/unfollow?model=project.task&res_id=1)'];
        yield 'first parameter' => ['[A](https://odoo.test/x?token=fake-1&a=1&b=2#top)', '[A](https://odoo.test/x?a=1&b=2#top)'];
        yield 'parameter in the middle' => ['![](/x?width=5&access_token=fake-1&height=6)', '![](/x?width=5&height=6)'];
        yield 'several' => ['[A](/x?token=fake-1&signup_token=fake-2&hash=fake-3&a=1&TOKEN=fake-4)', '[A](/x?a=1)'];
        yield 'only secrets' => ['[A](/x?token=fake-1&hash=fake-2)', '[A](/x)'];
        yield 'anchor' => ['[A](/x?token=fake-1#top)', '[A](/x#top)'];
        yield 'HTML entity' => ['[A](/x?a=1&amp;token=fake-1&amp;b=2)', '[A](/x?a=1&amp;b=2)'];
        yield 'title' => ['[A](/x?token=fake-1 "Title")', '[A](/x "Title")'];
        yield 'brackets before it' => ['[A](https://odoo.test/x?name=a(b)&token=fake-1)', '[A](https://odoo.test/x?name=a(b))'];
        yield 'plain address' => ['See https://odoo.test/x?access_token=fake-1. Next', 'See https://odoo.test/x. Next'];
        yield 'escaped name' => ['See https://odoo.test/x?access\_token=fake\_1 now', 'See https://odoo.test/x now'];
        yield 'bold address' => ['**https://odoo.test/x?token=fake-1**', '**https://odoo.test/x**'];
        yield 'dots in the value' => ['https://odoo.test/x?token=fake.1.a&b=2', 'https://odoo.test/x?b=2'];
        yield 'address as text' => ['[https://odoo.test/x?token=fake-1](https://odoo.test/x?token=fake-1)', '[https://odoo.test/x](https://odoo.test/x)'];
        yield 'encoded address' => [
            '[A](https://safe.test/?url=https%3A%2F%2Fodoo.test%2Fx%3Fa%3D1%26token%3Dfake-1%26b%3D2&data=5)',
            '[A](https://safe.test/?url=https%3A%2F%2Fodoo.test%2Fx%3Fa%3D1%26b%3D2&data=5)',
        ];
        yield 'encoded address, first parameter' => ['[A](https://safe.test/?url=https%3a%2f%2fodoo.test%3faccess_token%3dfake-1%26b%3d2)', '[A](https://safe.test/?url=https%3a%2f%2fodoo.test%3fb%3d2)'];
        yield 'encoded address, only parameter' => ['[A](https://safe.test/?url=https%3A%2F%2Fodoo.test%3Ftoken%3Dfake-1&data=5)', '[A](https://safe.test/?url=https%3A%2F%2Fodoo.test&data=5)'];
        yield 'padding in the name' => ["[A](/x?to\u{200B}ken=fake-1)", '[A](/x)'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function providePadding(): iterable
    {
        yield 'between words' => ["Hello \u{034F} \u{200B} \u{00A0}\u{200C} \u{FEFF} \u{00AD} Kim", 'Hello Kim'];
        yield 'only joiners and spaces' => ["Hello\u{200C}\u{00A0}\u{200C}\u{00A0}\u{200D}\u{00A0}Kim", 'Hello Kim'];
        yield 'without spaces' => ["Hel\u{200B}\u{034F}\u{200C}lo", 'Hello'];
        yield 'soft hyphen' => ["Ticket\u{00AD}system", 'Ticketsystem'];
        yield 'nothing else' => ["\u{034F} \u{200B} \u{034F}", ''];
        yield 'line of a quote' => ["> Hello\n> \u{034F} \u{200B} \u{034F} \n> Kim", "> Hello\n>\n> Kim"];
        yield 'own paragraph' => ["Hello\n\n\u{034F} \u{200B} \u{034F}\n\nKim", "Hello\n\n\n\nKim"];
        yield 'very long' => ['A'.str_repeat(" \u{034F} \u{200B}", 100_000).' B', 'A B'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideUnchangedTexts(): iterable
    {
        $texts = [
            'umlauts and paragraphs' => "Größe, Übergabe\n\nZweiter  Absatz\n\n    code",
            'joined emoji' => "Hi 👨\u{200D}👩\u{200D}👧 ❤\u{FE0F}\u{200D}🔥 done",
            'joiner in a word' => "می\u{200C}خواهم",
            'parameters without a secret' => '[A](https://odoo.test/x?tokens=1&token_type=2&hashtag=3)',
            'no address' => 'Really?token=1 or a&hash=2',
            'token in a sentence' => 'The token=5 is wrong, see [A](/x)?',
        ];

        foreach ($texts as $name => $text) {
            yield $name => [$text, $text];
        }
    }
}
