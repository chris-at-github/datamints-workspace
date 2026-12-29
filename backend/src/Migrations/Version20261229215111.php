<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229215111 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the files that wait for their transfer to Odoo.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ticket_file (id INT AUTO_INCREMENT NOT NULL, state VARCHAR(16) NOT NULL, transfer_started_at DATETIME DEFAULT NULL, odoo_attachment_id INT DEFAULT NULL, name VARCHAR(255) NOT NULL, mime_type VARCHAR(255) NOT NULL, size INT NOT NULL, storage_name VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, draft_id INT DEFAULT NULL, ticket_id INT DEFAULT NULL, INDEX IDX_BE442328A76ED395 (user_id), INDEX IDX_BE442328E2F3C5D1 (draft_id), INDEX IDX_BE442328700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ticket_file ADD CONSTRAINT FK_BE442328A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_file ADD CONSTRAINT FK_BE442328E2F3C5D1 FOREIGN KEY (draft_id) REFERENCES ticket_draft (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_file ADD CONSTRAINT FK_BE442328700047D2 FOREIGN KEY (ticket_id) REFERENCES odoo_ticket (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_file DROP FOREIGN KEY FK_BE442328A76ED395');
        $this->addSql('ALTER TABLE ticket_file DROP FOREIGN KEY FK_BE442328E2F3C5D1');
        $this->addSql('ALTER TABLE ticket_file DROP FOREIGN KEY FK_BE442328700047D2');
        $this->addSql('DROP TABLE ticket_file');
    }
}
