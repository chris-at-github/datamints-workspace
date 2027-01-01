<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231091000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let Claude create drafts and log what it does with them.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft ADD claude_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE mcp_call ADD draft_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE mcp_call ADD CONSTRAINT FK_C8399982E2F3C5D1 FOREIGN KEY (draft_id) REFERENCES ticket_draft (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_C8399982E2F3C5D1 ON mcp_call (draft_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mcp_call DROP FOREIGN KEY FK_C8399982E2F3C5D1');
        $this->addSql('DROP INDEX IDX_C8399982E2F3C5D1 ON mcp_call');
        $this->addSql('ALTER TABLE mcp_call DROP draft_id');
        $this->addSql('ALTER TABLE ticket_draft DROP claude_hash');
    }
}
