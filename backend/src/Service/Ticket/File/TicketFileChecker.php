<?php

declare(strict_types=1);

namespace App\Service\Ticket\File;

use App\Exception\ApiProblemException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds files that are too large, not allowed or not what their extension says. It is no virus scan.
 */
final readonly class TicketFileChecker
{
    public const int MAX_BYTES = 10 * 1024 * 1024;

    private const string TEXT = 'text';
    private const string EMAIL = 'email';

    /** @var array<string, array{0: string, 1: string, 2?: string}> by extension: MIME type, one of the kinds above or the expected start, main entry of a ZIP archive */
    private const array TYPES = [
        'png' => ['image/png', '~^\x89PNG\r\n\x1a\n~'],
        'jpg' => ['image/jpeg', '~^\xff\xd8\xff~'],
        'jpeg' => ['image/jpeg', '~^\xff\xd8\xff~'],
        'webp' => ['image/webp', '~^RIFF.{4}WEBP~s'],
        'gif' => ['image/gif', '~^GIF8[79]a~'],
        'pdf' => ['application/pdf', '~^%PDF-~'],
        'csv' => ['text/csv', self::TEXT],
        'txt' => ['text/plain', self::TEXT],
        'log' => ['text/plain', self::TEXT],
        'json' => ['application/json', self::TEXT],
        'md' => ['text/markdown', self::TEXT],
        // The names in a ZIP archive are not compressed, so the main entry can be found without unpacking.
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', '~^PK\x03\x04~', 'xl/workbook'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', '~^PK\x03\x04~', 'word/document'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', '~^PK\x03\x04~', 'ppt/presentation'],
        'zip' => ['application/zip', '~^PK(\x03\x04|\x05\x06)~'],
        'eml' => ['message/rfc822', self::EMAIL],
        'msg' => ['application/vnd.ms-outlook', '~^\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1~'],
    ];

    /**
     * @return string the MIME type
     *
     * @throws ApiProblemException
     */
    public function check(?UploadedFile $file): string
    {
        if (!$file instanceof UploadedFile) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'file_missing', 'The request has no file.');
        }

        // PHP discards a file above its own limits.
        if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true) || $file->isValid() && $file->getSize() > self::MAX_BYTES) {
            throw new ApiProblemException(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, 'file_too_large', \sprintf('A file can have %d MB at most.', self::MAX_BYTES / 1024 / 1024));
        }

        if (!$file->isValid()) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'file_incomplete', 'The file did not arrive completely.');
        }

        $content = $file->getContent();

        if ('' === $content) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'file_empty', 'The file is empty.');
        }

        $type = self::TYPES[strtolower($file->getClientOriginalExtension())]
            ?? throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'file_type_not_allowed', 'Allowed are '.implode(', ', array_keys(self::TYPES)).'.');

        if (!$this->matches($content, $type[1]) || !str_contains($content, $type[2] ?? '')) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'file_content_mismatch', 'The content of the file does not match its extension.');
        }

        return $type[0];
    }

    private function matches(string $content, string $expected): bool
    {
        return match ($expected) {
            // Not only UTF-8, Excel saves CSV files in another encoding.
            self::TEXT => $this->isText($content),
            // Starts with a header, e.g. "Received: from".
            self::EMAIL => $this->isText($content) && 1 === preg_match('~^(\xef\xbb\xbf)?[!-9;-\~]+:~', $content),
            default => 1 === preg_match($expected, $content),
        };
    }

    private function isText(string $content): bool
    {
        return !str_contains($content, "\0");
    }
}
