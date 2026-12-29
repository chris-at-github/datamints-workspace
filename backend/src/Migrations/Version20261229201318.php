<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229201318 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the ticket lists of the users.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ticket_entry (id INT AUTO_INCREMENT NOT NULL, last_activity_at DATETIME NOT NULL, archived_at DATETIME DEFAULT NULL, added_at DATETIME NOT NULL, user_id INT NOT NULL, ticket_id INT NOT NULL, UNIQUE INDEX UNIQ_311FEFBA76ED395700047D2 (user_id, ticket_id), INDEX IDX_311FEFBA76ED395 (user_id), INDEX IDX_311FEFB700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ticket_entry ADD CONSTRAINT FK_311FEFBA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_entry ADD CONSTRAINT FK_311FEFB700047D2 FOREIGN KEY (ticket_id) REFERENCES odoo_ticket (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_entry DROP FOREIGN KEY FK_311FEFBA76ED395');
        $this->addSql('ALTER TABLE ticket_entry DROP FOREIGN KEY FK_311FEFB700047D2');
        $this->addSql('DROP TABLE ticket_entry');
    }
}
