<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229201050 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add tickets, teams and projects from Odoo with the favorites and used groups of a user.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE group_usage (id INT AUTO_INCREMENT NOT NULL, pinned TINYINT NOT NULL, last_used_at DATETIME DEFAULT NULL, user_id INT NOT NULL, ticket_group_id INT NOT NULL, UNIQUE INDEX UNIQ_80C77517A76ED3957B3D25C6 (user_id, ticket_group_id), INDEX IDX_80C77517A76ED395 (user_id), INDEX IDX_80C775177B3D25C6 (ticket_group_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE odoo_group (id INT AUTO_INCREMENT NOT NULL, customer VARCHAR(255) NOT NULL, type VARCHAR(16) NOT NULL, odoo_id INT NOT NULL, name VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_E0E660C28CDE572992D0B5D5 (type, odoo_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE odoo_ticket (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(16) NOT NULL, odoo_id INT NOT NULL, number VARCHAR(64) NOT NULL, title LONGTEXT NOT NULL, stage VARCHAR(255) NOT NULL, ticket_group_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_9491E248CDE572992D0B5D5 (type, odoo_id), INDEX IDX_9491E247B3D25C6 (ticket_group_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ticket_favorite (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, ticket_id INT NOT NULL, UNIQUE INDEX UNIQ_EDAC7258A76ED395700047D2 (user_id, ticket_id), INDEX IDX_EDAC7258A76ED395 (user_id), INDEX IDX_EDAC7258700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE group_usage ADD CONSTRAINT FK_80C77517A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE group_usage ADD CONSTRAINT FK_80C775177B3D25C6 FOREIGN KEY (ticket_group_id) REFERENCES odoo_group (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE odoo_ticket ADD CONSTRAINT FK_9491E247B3D25C6 FOREIGN KEY (ticket_group_id) REFERENCES odoo_group (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE ticket_favorite ADD CONSTRAINT FK_EDAC7258A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_favorite ADD CONSTRAINT FK_EDAC7258700047D2 FOREIGN KEY (ticket_id) REFERENCES odoo_ticket (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE group_usage DROP FOREIGN KEY FK_80C77517A76ED395');
        $this->addSql('ALTER TABLE group_usage DROP FOREIGN KEY FK_80C775177B3D25C6');
        $this->addSql('ALTER TABLE odoo_ticket DROP FOREIGN KEY FK_9491E247B3D25C6');
        $this->addSql('ALTER TABLE ticket_favorite DROP FOREIGN KEY FK_EDAC7258A76ED395');
        $this->addSql('ALTER TABLE ticket_favorite DROP FOREIGN KEY FK_EDAC7258700047D2');
        $this->addSql('DROP TABLE group_usage');
        $this->addSql('DROP TABLE odoo_group');
        $this->addSql('DROP TABLE odoo_ticket');
        $this->addSql('DROP TABLE ticket_favorite');
    }
}
