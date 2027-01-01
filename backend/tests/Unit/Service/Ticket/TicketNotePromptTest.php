<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ticket;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Odoo\OdooTicketTexts;
use App\Dto\Ticket\NoteSuggestionRequest;
use App\Service\Ticket\ConversationWriter;
use App\Service\Ticket\Markdown\OdooHtmlNormalizer;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use App\Service\Ticket\Note\TicketNotePrompt;
use App\Service\Ticket\PromptReader;
use App\Service\Ticket\Stage\StageChoice;
use App\Service\Ticket\Stage\StagePrompt;
use PHPUnit\Framework\TestCase;

final class TicketNotePromptTest extends TestCase
{
    private TicketNotePrompt $prompt;

    protected function setUp(): void
    {
        $reader = new OdooMarkdownReader(new OdooHtmlNormalizer(), new OdooHtmlWriter());
        $this->prompt = new TicketNotePrompt(new PromptReader(\dirname(__DIR__, 4).'/prompts'), $reader, new ConversationWriter($reader), new StagePrompt(new StageChoice()));
    }

    public function testInstructionsNameEveryPartOfTheInputAndTheAnswer(): void
    {
        $instructions = $this->prompt->getInstructions();
        $input = $this->prompt->createInput(new NoteSuggestionRequest('Text'), $this->createTexts('<p>Text</p>'), [], null);
        preg_match_all('~^<(\w+)>$~m', $input, $matches);

        self::assertCount(9, $matches[1]);

        foreach ($matches[1] as $part) {
            self::assertStringContainsString('<'.$part.'>', $instructions);
        }

        foreach (TicketNotePrompt::SCHEMA['required'] as $field) {
            self::assertStringContainsString('`'.$field.'`', $instructions);
        }
    }

    public function testShortensLongDescriptions(): void
    {
        $input = $this->prompt->createInput(new NoteSuggestionRequest('Keywords'), $this->createTexts('<p>'.str_repeat('a', 100_000).'</p>'), [], null);

        self::assertLessThan(TicketNotePrompt::MAX_DESCRIPTION_LENGTH + 500, mb_strlen($input));
        self::assertStringContainsString('Keywords', $input);
    }

    private function createTexts(string $description): OdooTicketTexts
    {
        return OdooTicketTexts::fromRecord(OdooRecord::fromAnswer([['id' => 1, 'name' => 'Login', 'description' => $description, 'internal_description' => false]])[0]);
    }
}
