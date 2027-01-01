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
        foreach ([['ticket-note', 'note', 'Widerspruch'], ['ticket-edit', 'change', 'Widerspruch'], ['ticket-draft', 'draft', 'Antwort']] as [$prompt, $rules, $next]) {
            $text = trim($this->reader->read('rules/'.$rules));

            self::assertStringContainsString("\n\n".$text."\n\n## ".$next, $this->reader->read($prompt));
            self::assertStringEndsWith("\n\n".$text, trim($this->reader->read('claude/'.$rules)));
        }
    }

    public function testMessagesFollowTheSameRules(): void
    {
        $message = trim($this->reader->read('rules/message'));
        $stage = trim($this->reader->read('rules/stage'));

        self::assertStringContainsString("\n\n".$message."\n\n## Widerspruch", $this->reader->read('ticket-message'));
        self::assertStringEndsWith("\n\n".$message."\n\n".$stage, trim($this->reader->read('claude/message')));
    }

    public function testOnlyTheAiGetsTheRulesForClosing(): void
    {
        $closing = trim($this->reader->read('rules/closing'));

        foreach (['ticket-note', 'ticket-message'] as $prompt) {
            self::assertStringContainsString("\n\n".$closing."\n\n## Rückmeldung", $this->reader->read($prompt));
        }

        foreach (WritingTask::cases() as $task) {
            self::assertStringNotContainsString($closing, $this->reader->read('claude/'.$task->value));
            self::assertStringNotContainsString('`done`', $this->reader->read('claude/'.$task->value));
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
