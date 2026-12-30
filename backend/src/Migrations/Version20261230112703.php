<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230112703 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the texts from before a change of a ticket.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ticket_revision (id INT AUTO_INCREMENT NOT NULL, written_hashes JSON NOT NULL, previous_values JSON NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, ticket_id INT NOT NULL, INDEX IDX_E80AE94D8B8E8428 (created_at), INDEX IDX_E80AE94DA76ED395 (user_id), INDEX IDX_E80AE94D700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ticket_revision ADD CONSTRAINT FK_E80AE94DA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_revision ADD CONSTRAINT FK_E80AE94D700047D2 FOREIGN KEY (ticket_id) REFERENCES odoo_ticket (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_revision DROP FOREIGN KEY FK_E80AE94DA76ED395');
        $this->addSql('ALTER TABLE ticket_revision DROP FOREIGN KEY FK_E80AE94D700047D2');
        $this->addSql('DROP TABLE ticket_revision');
    }
}
