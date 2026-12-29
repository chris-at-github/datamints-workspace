<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229205739 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the ticket drafts of the users.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ticket_draft (id INT AUTO_INCREMENT NOT NULL, description MEDIUMTEXT NOT NULL, internal_description MEDIUMTEXT NOT NULL, include_raw_text TINYINT NOT NULL, state VARCHAR(16) NOT NULL, creation_started_at DATETIME DEFAULT NULL, odoo_id INT DEFAULT NULL, last_activity_at DATETIME NOT NULL, archived_at DATETIME DEFAULT NULL, title LONGTEXT NOT NULL, raw_text MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL, target_group_id INT DEFAULT NULL, ticket_id INT DEFAULT NULL, user_id INT NOT NULL, parent_id INT DEFAULT NULL, INDEX IDX_6E4CF51F24FF092E (target_group_id), INDEX IDX_6E4CF51F700047D2 (ticket_id), INDEX IDX_6E4CF51FA76ED395 (user_id), INDEX IDX_6E4CF51F727ACA70 (parent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ticket_draft ADD CONSTRAINT FK_6E4CF51F24FF092E FOREIGN KEY (target_group_id) REFERENCES odoo_group (id)');
        $this->addSql('ALTER TABLE ticket_draft ADD CONSTRAINT FK_6E4CF51F700047D2 FOREIGN KEY (ticket_id) REFERENCES odoo_ticket (id)');
        $this->addSql('ALTER TABLE ticket_draft ADD CONSTRAINT FK_6E4CF51FA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_draft ADD CONSTRAINT FK_6E4CF51F727ACA70 FOREIGN KEY (parent_id) REFERENCES odoo_ticket (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft DROP FOREIGN KEY FK_6E4CF51F24FF092E');
        $this->addSql('ALTER TABLE ticket_draft DROP FOREIGN KEY FK_6E4CF51F700047D2');
        $this->addSql('ALTER TABLE ticket_draft DROP FOREIGN KEY FK_6E4CF51FA76ED395');
        $this->addSql('ALTER TABLE ticket_draft DROP FOREIGN KEY FK_6E4CF51F727ACA70');
        $this->addSql('DROP TABLE ticket_draft');
    }
}
