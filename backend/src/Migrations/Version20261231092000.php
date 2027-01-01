<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231092000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the target of a draft from before a change of Claude.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft ADD previous_target_group_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE ticket_draft ADD CONSTRAINT FK_6E4CF51F684B1CCC FOREIGN KEY (previous_target_group_id) REFERENCES odoo_group (id)');
        $this->addSql('CREATE INDEX IDX_6E4CF51F684B1CCC ON ticket_draft (previous_target_group_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft DROP FOREIGN KEY FK_6E4CF51F684B1CCC');
        $this->addSql('DROP INDEX IDX_6E4CF51F684B1CCC ON ticket_draft');
        $this->addSql('ALTER TABLE ticket_draft DROP previous_target_group_id');
    }
}
