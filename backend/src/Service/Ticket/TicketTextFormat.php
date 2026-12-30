<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\PreparedTexts;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketDraftTexts;
use App\Exception\Ai\AiAnswerException;

/**
 * How texts are sent to the AI and come back. The schema is the one for the texts of drafts.
 */
final readonly class TicketTextFormat
{
    public const array SCHEMA = [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string'],
            'description' => ['type' => 'string'],
            'internalDescription' => ['type' => 'string'],
            'feedback' => ['type' => 'string'],
        ],
        'required' => ['title', 'description', 'internalDescription', 'feedback'],
        'additionalProperties' => false,
    ];

    // Tells the AI that a text is empty and not forgotten.
    private const string EMPTY = '(leer)';

    /**
     * @param array<string, string> $parts texts by their name
     */
    public static function write(array $parts): string
    {
        return implode("\n\n", array_map(
            static fn (string $name, string $text): string => \sprintf("<%1\$s>\n%2\$s\n</%1\$s>", $name, '' === trim($text) ? self::EMPTY : trim($text)),
            array_keys($parts),
            $parts,
        ));
    }

    /**
     * @param array<array-key, mixed> $answer
     *
     * @throws AiAnswerException if a text is missing, or the ticket could not be saved with it
     */
    public static function read(array $answer): PreparedTexts
    {
        $title = self::readText($answer, 'title', TicketDraftRequest::MAX_TITLE_LENGTH);

        if ('' === $title) {
            throw new AiAnswerException('The AI returned no title.');
        }

        return new PreparedTexts(
            new TicketDraftTexts(
                $title,
                self::readText($answer, 'description', TicketDraftRequest::MAX_TEXT_LENGTH),
                self::readText($answer, 'internalDescription', TicketDraftRequest::MAX_TEXT_LENGTH),
            ),
            self::readText($answer, 'feedback', TicketDraftRequest::MAX_TEXT_LENGTH),
        );
    }

    /**
     * @param array<array-key, mixed> $answer
     *
     * @throws AiAnswerException if the text is missing or too long
     */
    public static function readText(array $answer, string $name, int $maxLength): string
    {
        $text = $answer[$name] ?? null;

        if (!\is_string($text) || mb_strlen($text) > $maxLength) {
            throw new AiAnswerException(\sprintf('The AI returned no usable "%s".', $name));
        }

        $text = trim($text);

        return self::EMPTY === $text ? '' : $text;
    }
}
