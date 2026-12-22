<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222203500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store optional mail transport settings and encrypted credentials.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mail_settings ADD transport_options JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mail_settings DROP transport_options');
    }
}
