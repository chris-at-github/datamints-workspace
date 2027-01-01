<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Count the versions of a draft.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft ADD version INT DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE ticket_draft MODIFY version INT NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft DROP version');
    }
}
