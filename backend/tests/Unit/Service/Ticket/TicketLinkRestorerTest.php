<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Exception\ApiProblemException;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\Markdown\ClaudeTextCleaner;
use App\Service\Ticket\Markdown\TicketLinkRestorer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TicketLinkRestorerTest extends TestCase
{
    private ClaudeTextCleaner $cleaner;
    private TicketLinkRestorer $restorer;

    protected function setUp(): void
    {
        $this->cleaner = new ClaudeTextCleaner();
        $this->restorer = new TicketLinkRestorer($this->cleaner, new OdooConfiguration('https://odoo.test'));
    }

    #[DataProvider('provideTexts')]
    public function testRestoresWhatWasCleaned(string $text): void
    {
        $cleaned = $this->cleaner->clean($text);

        self::assertStringNotContainsString('fake', $cleaned);
        self::assertSame("New\n\n".$text, $this->restorer->restore("New\n\n".$cleaned, $text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTexts(): iterable
    {
        yield 'image' => ['![Screen](/web/image/12-abc/image.png?access_token=fake-1)'];
        yield 'image with title' => ['![Screen](/web/image/12?access_token=fake-1 "Title")'];
        yield 'several parameters' => ['[A](https://odoo.test/mail/unfollow?token=fake-1&a=1&hash=fake-2)'];
        yield 'brackets' => ['[A](https://odoo.test/x_(1)?token=fake-1) (see https://odoo.test/y?token=fake-2)'];
        yield 'plain address' => ['See https://odoo.test/x?access_token=fake-1. **https://odoo.test/y?token=fake-2**'];
        yield 'address as text' => ['[https://odoo.test/x?token=fake-1](https://odoo.test/x?token=fake-1)'];
        yield 'encoded address' => ['[A](https://safe.test/?url=https%3A%2F%2Fodoo.test%3Ftoken%3Dfake-1&data=5)'];
        yield 'same address, same token' => ['![](/web/image/1?access_token=fake-1) ![](/web/image/1?access_token=fake-1)'];
        yield 'same address, different tokens' => ['![](/web/image/1?access_token=fake-1) ![](/web/image/1?access_token=fake-2)'];
    }

    public function testRestoresARepeatedLink(): void
    {
        self::assertSame(
            '![](/web/image/1?access_token=x) and ![](/web/image/1?access_token=x)',
            $this->restorer->restore('![](/web/image/1) and ![](/web/image/1)', '![](/web/image/1?access_token=x)'),
        );
    }

    public function testFindsLinksInOtherTextsOfTheTicket(): void
    {
        self::assertSame('![](/web/image/1?access_token=x)', $this->restorer->restore('![](/web/image/1)', '', ['Other', '![](/web/image/1?access_token=x)']));
    }

    public function testTokenOfAnotherLinkStaysInItsText(): void
    {
        self::assertSame('[Login](https://example.com/login)', $this->restorer->restore('[Login](https://example.com/login)', '', ['[Login](https://example.com/login?token=x)']));
    }

    public function testKnowsWhichFilesAreNew(): void
    {
        self::assertTrue($this->restorer->hasNewFile('![](/web/image/1)', '![](/web/image/2?access_token=x)'));
        self::assertFalse($this->restorer->hasNewFile('![](/web/image/2) [Docs](https://example.com)', '![](/web/image/2?access_token=x)'));
    }

    #[DataProvider('provideUnchangedTexts')]
    public function testLeavesOtherLinksAsTheyAre(string $text): void
    {
        self::assertSame($text, $this->restorer->restore($text, '![](/web/image/2)'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnchangedTexts(): iterable
    {
        yield 'new link' => ['[Docs](https://example.com/web/image/1?a=1)'];
        yield 'image the ticket has without a token' => ['![](/web/image/2)'];
        yield 'no link' => ['The path /web/image/1 is wrong.'];
        yield 'empty target' => ['[A]()'];
    }

    #[DataProvider('provideUnknownFiles')]
    public function testRefusesFilesNobodyCouldOpen(string $text): void
    {
        $this->expectException(ApiProblemException::class);

        $this->restorer->restore($text, '![](/web/image/1?access_token=x) ![](/web/image/1?access_token=y)');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnknownFiles(): iterable
    {
        yield 'unknown image' => ['![](/web/image/2)'];
        yield 'unknown file with address' => ['https://odoo.test/web/content/2?download=true'];
        yield 'one of two different tokens' => ['![](/web/image/1)'];
    }
}
