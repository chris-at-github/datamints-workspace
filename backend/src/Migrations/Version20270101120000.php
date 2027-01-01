<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Name fields after the assistant instead of Claude.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft RENAME COLUMN by_claude TO by_assistant, RENAME COLUMN claude_hash TO assistant_hash');
        // MariaDB cannot rename a JSON column, because its check names the column.
        $this->addSql('ALTER TABLE ticket_note RENAME COLUMN claude_text_hash TO assistant_text_hash, CHANGE claude_files assistant_files JSON NOT NULL');
        // Only matches the key: quotes within a text are escaped.
        $this->addSql("UPDATE ticket_draft SET previous_texts = REPLACE(previous_texts, '\"byClaude\":', '\"byAssistant\":') WHERE previous_texts IS NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE ticket_draft SET previous_texts = REPLACE(previous_texts, '\"byAssistant\":', '\"byClaude\":') WHERE previous_texts IS NOT NULL");
        $this->addSql('ALTER TABLE ticket_note RENAME COLUMN assistant_text_hash TO claude_text_hash, CHANGE assistant_files claude_files JSON NOT NULL');
        $this->addSql('ALTER TABLE ticket_draft RENAME COLUMN by_assistant TO by_claude, RENAME COLUMN assistant_hash TO claude_hash');
    }
}
