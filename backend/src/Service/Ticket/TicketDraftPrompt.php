<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\PreparedTexts;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Exception\Ai\AiAnswerException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What the AI gets to prepare a draft, and what it has to answer.
 */
final readonly class TicketDraftPrompt
{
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

        return TicketTextFormat::write($parts);
    }

    /**
     * @param array<array-key, mixed> $answer
     *
     * @throws AiAnswerException if a text is missing, or the draft could not be saved with it
     */
    public function readAnswer(array $answer): PreparedTexts
    {
        $prepared = TicketTextFormat::read($answer);

        return '' === $prepared->texts->description ? throw new AiAnswerException('The AI returned no description.') : $prepared;
    }
}
