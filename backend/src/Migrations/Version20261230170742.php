<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230170742 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the notes written in the workspace and their files.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ticket_note (id INT AUTO_INCREMENT NOT NULL, state VARCHAR(16) NOT NULL, posting_started_at DATETIME DEFAULT NULL, odoo_message_id INT DEFAULT NULL, text MEDIUMTEXT NOT NULL, message_key VARCHAR(128) NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, ticket_id INT NOT NULL, UNIQUE INDEX UNIQ_FD66EF2CA3A52145 (message_key), INDEX IDX_FD66EF2CA76ED395 (user_id), INDEX IDX_FD66EF2C700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ticket_note ADD CONSTRAINT FK_FD66EF2CA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_note ADD CONSTRAINT FK_FD66EF2C700047D2 FOREIGN KEY (ticket_id) REFERENCES odoo_ticket (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_file ADD note_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE ticket_file ADD CONSTRAINT FK_BE44232826ED0855 FOREIGN KEY (note_id) REFERENCES ticket_note (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_BE44232826ED0855 ON ticket_file (note_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_file DROP FOREIGN KEY FK_BE44232826ED0855');
        $this->addSql('DROP INDEX IDX_BE44232826ED0855 ON ticket_file');
        $this->addSql('ALTER TABLE ticket_file DROP note_id');
        $this->addSql('ALTER TABLE ticket_note DROP FOREIGN KEY FK_FD66EF2CA76ED395');
        $this->addSql('ALTER TABLE ticket_note DROP FOREIGN KEY FK_FD66EF2C700047D2');
        $this->addSql('DROP TABLE ticket_note');
    }
}
