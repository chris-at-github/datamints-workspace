<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\PreparedTexts;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketDraftTexts;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Exception\Ai\AiAnswerException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What the AI gets to prepare a draft, and what it has to answer.
 */
final readonly class TicketDraftPrompt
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

    public function __construct(
        #[Autowire('%kernel.project_dir%/prompts/ticket-draft.md')]
        private string $path,
    ) {
    }

    /**
     * Read every time, so changed rules apply at once.
     */
    public function getInstructions(): string
    {
        $instructions = file_get_contents($this->path);

        return false === $instructions ? throw new \RuntimeException('The prompt file cannot be read.') : $instructions;
    }

    public function createInput(TicketDraft $draft, string $instruction): string
    {
        $parts = [
            'rohtext' => $draft->getRawText(),
            'titel' => $draft->getTitle(),
            // As long as it is only a copy of the raw text there is nothing to revise yet.
            'beschreibung' => $draft->getDescription() === $draft->getRawText() ? '' : $draft->getDescription(),
            'interne_beschreibung' => $draft->getInternalDescription(),
            'zusatzanweisung' => $instruction,
        ];

        if ($draft->getParent() instanceof Ticket) {
            $parts = ['hauptaufgabe' => $draft->getParent()->getTitle(), ...$parts];
        }

        return implode("\n\n", array_map(
            static fn (string $name, string $text): string => \sprintf("<%1\$s>\n%2\$s\n</%1\$s>", $name, '' === trim($text) ? self::EMPTY : trim($text)),
            array_keys($parts),
            $parts,
        ));
    }

    /**
     * @param array<array-key, mixed> $answer
     *
     * @throws AiAnswerException if a text is missing, or the draft could not be saved with it
     */
    public function readAnswer(array $answer): PreparedTexts
    {
        $title = $this->readText($answer, 'title', TicketDraftRequest::MAX_TITLE_LENGTH);
        $description = $this->readText($answer, 'description', TicketDraftRequest::MAX_TEXT_LENGTH);

        if ('' === $title || '' === $description) {
            throw new AiAnswerException('The AI returned no title or no description.');
        }

        return new PreparedTexts(
            new TicketDraftTexts($title, $description, $this->readText($answer, 'internalDescription', TicketDraftRequest::MAX_TEXT_LENGTH)),
            $this->readText($answer, 'feedback', TicketDraftRequest::MAX_TEXT_LENGTH),
        );
    }

    /**
     * @param array<array-key, mixed> $answer
     */
    private function readText(array $answer, string $name, int $maxLength): string
    {
        $text = $answer[$name] ?? null;

        if (!\is_string($text) || mb_strlen($text) > $maxLength) {
            throw new AiAnswerException(\sprintf('The AI returned no usable "%s".', $name));
        }

        $text = trim($text);

        return self::EMPTY === $text ? '' : $text;
    }
}
