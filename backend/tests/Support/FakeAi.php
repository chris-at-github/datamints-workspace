<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Dto\Ai\AiAnswer;
use App\Exception\Ai\AiException;
use App\Service\Ai\AiClient;

/**
 * Replaces the AI provider. Remembers what it was asked and gives a fixed answer.
 */
final class FakeAi implements AiClient
{
    /** @var list<string> */
    public array $inputs = [];

    /** @var array<string, mixed> */
    public array $answer = [
        'title' => 'Prepared title',
        'description' => "## Ziel\nPrepared description",
        'internalDescription' => 'Prepared internal description',
        'text' => 'Revised text',
        'note' => 'Worded note',
        'message' => 'Hallo Kim, it is done.',
        'stage' => 'unchanged',
        'contradiction' => '',
        'feedback' => 'The deadline is missing.',
    ];

    public ?AiException $exception = null;

    /** @var (\Closure(): void)|null what happens while the AI works */
    public ?\Closure $meanwhile = null;

    public function ask(string $instructions, string $input, array $schema): AiAnswer
    {
        $this->inputs[] = $input;
        $this->meanwhile?->__invoke();

        return $this->exception instanceof AiException ? throw $this->exception : new AiAnswer($this->answer, 'fake', 1, 1);
    }
}
