<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230210127 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the requests of Claude for the release of tickets.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE release_request (id INT AUTO_INCREMENT NOT NULL, candidates JSON NOT NULL, rejected_at DATETIME DEFAULT NULL, number VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_E5E2F320A76ED39596901F54 (user_id, number), INDEX IDX_E5E2F320A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE release_request ADD CONSTRAINT FK_E5E2F320A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE release_request DROP FOREIGN KEY FK_E5E2F320A76ED395');
        $this->addSql('DROP TABLE release_request');
    }
}
