<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket\File;

use App\Exception\ApiProblemException;
use App\Service\Ticket\File\TicketFileChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class TicketFileCheckerTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'ticket-file');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
    }

    #[DataProvider('provideAllowedFiles')]
    public function testAcceptsAllowedFiles(string $name, string $content, string $mimeType): void
    {
        self::assertSame($mimeType, new TicketFileChecker()->check($this->createFile($name, $content)));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideAllowedFiles(): iterable
    {
        yield 'png' => ['a.png', "\x89PNG\r\n\x1a\n\0", 'image/png'];
        yield 'jpg in capitals' => ['A.JPG', "\xff\xd8\xff\xe0\0", 'image/jpeg'];
        yield 'jpeg' => ['a.jpeg', "\xff\xd8\xff\xe0\0", 'image/jpeg'];
        yield 'webp' => ['a.webp', "RIFF\n\0\0\0WEBPVP8", 'image/webp'];
        yield 'gif' => ['a.gif', 'GIF89a', 'image/gif'];
        yield 'pdf' => ['a.pdf', "%PDF-1.7\n", 'application/pdf'];
        yield 'csv of Excel, not UTF-8' => ['a.csv', "Stra\xdfe;1", 'text/csv'];
        yield 'txt' => ['a.txt', 'Grüße', 'text/plain'];
        yield 'log' => ['error.log.LOG', 'x', 'text/plain'];
        yield 'json' => ['a.json', '{}', 'application/json'];
        yield 'md' => ['a.md', '# A', 'text/markdown'];
        yield 'xlsx' => ['a.xlsx', "PK\x03\x04\0\nxl/workbook.xml\0", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        yield 'docx' => ['a.docx', "PK\x03\x04\0\nword/document.xml\0", 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
        yield 'docx of Word Online' => ['a.docx', "PK\x03\x04\0word/document2.xml\0", 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
        yield 'pptx' => ['a.pptx', "PK\x03\x04\0ppt/presentation.xml\0", 'application/vnd.openxmlformats-officedocument.presentationml.presentation'];
        yield 'zip' => ['a.zip', "PK\x03\x04\0", 'application/zip'];
        yield 'eml' => ['a.eml', "Received: from mail\r\nSubject: Hi", 'message/rfc822'];
        yield 'msg' => ['a.msg', "\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1\0", 'application/vnd.ms-outlook'];
    }

    #[DataProvider('provideRefusedFiles')]
    public function testRefusesOtherFiles(string $name, string $content, string $code): void
    {
        $this->assertRefused($code, $this->createFile($name, $content));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideRefusedFiles(): iterable
    {
        yield 'program' => ['a.exe', 'MZ', 'file_type_not_allowed'];
        yield 'page' => ['a.html', '<p>', 'file_type_not_allowed'];
        yield 'no extension' => ['README', 'x', 'file_type_not_allowed'];
        yield 'program as image' => ['a.png', 'MZ', 'file_content_mismatch'];
        yield 'program as text' => ['a.txt', "MZ\0", 'file_content_mismatch'];
        yield 'zip as xlsx' => ['a.xlsx', "PK\x03\x04\0readme.txt", 'file_content_mismatch'];
        yield 'text as email' => ['a.eml', 'Hello there', 'file_content_mismatch'];
        yield 'empty' => ['a.txt', '', 'file_empty'];
        yield 'too large' => ['a.txt', str_repeat('a', TicketFileChecker::MAX_BYTES + 1), 'file_too_large'];
    }

    public function testFindsTheMainEntryOfALargeOfficeFile(): void
    {
        $content = "PK\x03\x04".str_repeat("\0a", 4 * 1024 * 1024).'xl/workbook.xml'.str_repeat("\0", 1024 * 1024);

        self::assertStringEndsWith('sheet', new TicketFileChecker()->check($this->createFile('a.xlsx', $content)));
    }

    public function testRefusesUploadsThatFailed(): void
    {
        $this->assertRefused('file_missing', null);
        $this->assertRefused('file_too_large', new UploadedFile($this->path, 'a.txt', error: \UPLOAD_ERR_INI_SIZE, test: true));
        $this->assertRefused('file_incomplete', new UploadedFile($this->path, 'a.txt', error: \UPLOAD_ERR_PARTIAL, test: true));
    }

    private function assertRefused(string $code, ?UploadedFile $file): void
    {
        try {
            new TicketFileChecker()->check($file);
            self::fail('The file was accepted.');
        } catch (ApiProblemException $exception) {
            self::assertSame($code, $exception->problemCode);
        }
    }

    private function createFile(string $name, string $content): UploadedFile
    {
        file_put_contents($this->path, $content);

        return new UploadedFile($this->path, $name, test: true);
    }
}
