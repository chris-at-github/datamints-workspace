<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228231736 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the users who sign in with Odoo.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(255) DEFAULT NULL, encrypted_odoo_key LONGTEXT DEFAULT NULL, odoo_key_rejected TINYINT NOT NULL, odoo_id INT NOT NULL, name VARCHAR(255) NOT NULL, language VARCHAR(16) DEFAULT NULL, time_zone VARCHAR(64) DEFAULT NULL, UNIQUE INDEX UNIQ_88BDF3E992D0B5D5 (odoo_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE app_user');
    }
}
