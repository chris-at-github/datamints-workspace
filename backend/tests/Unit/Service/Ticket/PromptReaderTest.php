<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Enum\WritingTask;
use App\Service\Ticket\PromptReader;
use PHPUnit\Framework\TestCase;

final class PromptReaderTest extends TestCase
{
    private PromptReader $reader;

    protected function setUp(): void
    {
        $this->reader = new PromptReader(\dirname(__DIR__, 4).'/prompts');
    }

    public function testClaudeAndTheAiFollowTheSameRules(): void
    {
        foreach (['ticket-note' => 'note', 'ticket-edit' => 'change'] as $prompt => $rules) {
            $text = trim($this->reader->read('rules/'.$rules));

            self::assertStringContainsString("\n\n".$text."\n\n## Widerspruch", $this->reader->read($prompt));
            self::assertStringEndsWith("\n\n".$text, trim($this->reader->read('claude/'.$rules)));
        }
    }

    public function testEveryTaskHasCompleteRules(): void
    {
        foreach (WritingTask::cases() as $task) {
            $text = $this->reader->read('claude/'.$task->value);

            self::assertStringContainsString('## Grundregeln', $text);
            self::assertStringNotContainsString('{{', $text);
        }
    }
}
