<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the texts of prompts/. "{{rules/note}}" on a line of its own stands for the content of rules/note.md, so the AI
 * of the workspace and Claude Code follow the same rules.
 */
final readonly class PromptReader
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/prompts')]
        private string $directory,
    ) {
    }

    /**
     * Read every time, so changed rules apply at once.
     *
     * @param string $name path below prompts/ without extension
     */
    public function read(string $name): string
    {
        $text = file_get_contents(\sprintf('%s/%s.md', $this->directory, $name));

        if (false === $text) {
            throw new \RuntimeException('The prompt file cannot be read.');
        }

        return preg_replace_callback('~^\{\{(rules/[a-z]+)\}\}$~m', fn (array $match): string => rtrim($this->read($match[1])), $text)
            ?? throw new \RuntimeException('The prompt file cannot be parsed.');
    }
}
