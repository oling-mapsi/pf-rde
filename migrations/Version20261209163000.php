<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209163000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Trace la prise de connaissance de la notice de confidentialite lors de l inscription professionnelle.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD privacy_notice_accepted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, ADD privacy_notice_version VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP privacy_notice_accepted_at, DROP privacy_notice_version');
    }
}
