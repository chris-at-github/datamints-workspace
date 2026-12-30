<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230204050 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the personal tokens for Claude Code.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mcp_token (id INT AUTO_INCREMENT NOT NULL, last_used_at DATETIME DEFAULT NULL, hash VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_9DE4E92AD1B862B8 (hash), UNIQUE INDEX UNIQ_9DE4E92AA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE mcp_token ADD CONSTRAINT FK_9DE4E92AA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mcp_token DROP FOREIGN KEY FK_9DE4E92AA76ED395');
        $this->addSql('DROP TABLE mcp_token');
    }
}
