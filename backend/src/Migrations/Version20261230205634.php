<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230205634 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the release of tickets for Claude. Existing tickets and drafts stay unreleased.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft ADD release_ticket TINYINT NOT NULL');
        $this->addSql('ALTER TABLE ticket_entry ADD released_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft DROP release_ticket');
        $this->addSql('ALTER TABLE ticket_entry DROP released_at');
    }
}
