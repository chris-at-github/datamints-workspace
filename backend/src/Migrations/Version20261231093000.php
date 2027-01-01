<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231093000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let Claude send files to addresses that work once.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE file_upload (id INT AUTO_INCREMENT NOT NULL, used_at DATETIME DEFAULT NULL, token_hash VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, draft_id INT DEFAULT NULL, ticket_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_AFAAC0A0B3BC57DA (token_hash), INDEX IDX_AFAAC0A0A76ED395 (user_id), INDEX IDX_AFAAC0A0E2F3C5D1 (draft_id), INDEX IDX_AFAAC0A0700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE file_upload ADD CONSTRAINT FK_AFAAC0A0A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE file_upload ADD CONSTRAINT FK_AFAAC0A0E2F3C5D1 FOREIGN KEY (draft_id) REFERENCES ticket_draft (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE file_upload ADD CONSTRAINT FK_AFAAC0A0700047D2 FOREIGN KEY (ticket_id) REFERENCES odoo_ticket (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_file ADD upload_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE ticket_file ADD CONSTRAINT FK_BE442328CCCFBA31 FOREIGN KEY (upload_id) REFERENCES file_upload (id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_BE442328CCCFBA31 ON ticket_file (upload_id)');
        $this->addSql('ALTER TABLE ticket_note ADD claude_files JSON DEFAULT NULL');
        $this->addSql("UPDATE ticket_note SET claude_files = '[]'");
        $this->addSql('ALTER TABLE ticket_note MODIFY claude_files JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_note DROP claude_files');
        $this->addSql('ALTER TABLE ticket_file DROP FOREIGN KEY FK_BE442328CCCFBA31');
        $this->addSql('DROP INDEX UNIQ_BE442328CCCFBA31 ON ticket_file');
        $this->addSql('ALTER TABLE ticket_file DROP upload_id');
        $this->addSql('DROP TABLE file_upload');
    }
}
