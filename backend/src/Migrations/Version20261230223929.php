<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230223929 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mark what Claude writes and log what it changed.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mcp_call ADD details JSON DEFAULT NULL');
        $this->addSql("UPDATE mcp_call SET details = '[]'");
        $this->addSql('ALTER TABLE mcp_call MODIFY details JSON NOT NULL');
        $this->addSql('ALTER TABLE ticket_draft ADD by_claude TINYINT NOT NULL');
        $this->addSql('ALTER TABLE ticket_note ADD posted_at DATETIME DEFAULT NULL, ADD claude_text_hash VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mcp_call DROP details');
        $this->addSql('ALTER TABLE ticket_draft DROP by_claude');
        $this->addSql('ALTER TABLE ticket_note DROP posted_at, DROP claude_text_hash');
    }
}
