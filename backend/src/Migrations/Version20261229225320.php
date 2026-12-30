<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229225320 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the feedback of the AI and the texts for an undo to the drafts.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft ADD ai_feedback MEDIUMTEXT NOT NULL, ADD previous_texts JSON DEFAULT NULL, ADD changed_since_ai TINYINT NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_draft DROP ai_feedback, DROP previous_texts, DROP changed_since_ai');
    }
}
