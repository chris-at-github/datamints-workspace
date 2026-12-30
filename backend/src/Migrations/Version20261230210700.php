<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230210700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the log of the calls Claude makes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mcp_call (id INT AUTO_INCREMENT NOT NULL, number VARCHAR(64) NOT NULL, result VARCHAR(64) NOT NULL, tool VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, ticket_id INT DEFAULT NULL, user_id INT NOT NULL, INDEX IDX_C83999828B8E8428 (created_at), INDEX IDX_C8399982700047D2 (ticket_id), INDEX IDX_C8399982A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE mcp_call ADD CONSTRAINT FK_C8399982700047D2 FOREIGN KEY (ticket_id) REFERENCES odoo_ticket (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE mcp_call ADD CONSTRAINT FK_C8399982A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mcp_call DROP FOREIGN KEY FK_C8399982700047D2');
        $this->addSql('ALTER TABLE mcp_call DROP FOREIGN KEY FK_C8399982A76ED395');
        $this->addSql('DROP TABLE mcp_call');
    }
}
