<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Messages to the customer, and stages that change with a message or note.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE customer_message (id INT AUTO_INCREMENT NOT NULL, state VARCHAR(16) NOT NULL, posting_started_at DATETIME DEFAULT NULL, odoo_message_id INT DEFAULT NULL, posted_at DATETIME DEFAULT NULL, target_stage_id INT DEFAULT NULL, seen_stage_id INT DEFAULT NULL, text MEDIUMTEXT NOT NULL, message_key VARCHAR(128) NOT NULL, created_at DATETIME NOT NULL, version INT NOT NULL, attachment_ids JSON NOT NULL, proposed_stage VARCHAR(16) DEFAULT NULL, user_id INT NOT NULL, ticket_id INT NOT NULL, UNIQUE INDEX UNIQ_AA6094C1A3A52145 (message_key), INDEX IDX_AA6094C1A76ED395 (user_id), INDEX IDX_AA6094C1700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE customer_message ADD CONSTRAINT FK_AA6094C1A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE customer_message ADD CONSTRAINT FK_AA6094C1700047D2 FOREIGN KEY (ticket_id) REFERENCES odoo_ticket (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_file ADD customer_message_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE ticket_file ADD CONSTRAINT FK_BE442328AEB317AB FOREIGN KEY (customer_message_id) REFERENCES customer_message (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_BE442328AEB317AB ON ticket_file (customer_message_id)');
        $this->addSql('ALTER TABLE ticket_note ADD target_stage_id INT DEFAULT NULL, ADD seen_stage_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_note DROP target_stage_id, DROP seen_stage_id');
        $this->addSql('ALTER TABLE ticket_file DROP FOREIGN KEY FK_BE442328AEB317AB');
        $this->addSql('DROP INDEX IDX_BE442328AEB317AB ON ticket_file');
        $this->addSql('ALTER TABLE ticket_file DROP customer_message_id');
        $this->addSql('DROP TABLE customer_message');
    }
}
