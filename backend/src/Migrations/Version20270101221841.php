<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101221841 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Messages the assistant prepares, files for them and stages it changes with a note.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_message ADD assistant_hash VARCHAR(64) DEFAULT NULL, ADD assistant_version INT DEFAULT NULL, ADD previous_state JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE file_upload ADD customer_message_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE file_upload ADD CONSTRAINT FK_AFAAC0A0AEB317AB FOREIGN KEY (customer_message_id) REFERENCES customer_message (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_AFAAC0A0AEB317AB ON file_upload (customer_message_id)');
        $this->addSql('ALTER TABLE ticket_note ADD assistant_stage_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_message DROP assistant_hash, DROP assistant_version, DROP previous_state');
        $this->addSql('ALTER TABLE file_upload DROP FOREIGN KEY FK_AFAAC0A0AEB317AB');
        $this->addSql('DROP INDEX IDX_AFAAC0A0AEB317AB ON file_upload');
        $this->addSql('ALTER TABLE file_upload DROP customer_message_id');
        $this->addSql('ALTER TABLE ticket_note DROP assistant_stage_id');
    }
}
