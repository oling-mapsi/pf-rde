<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210113000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la configuration avancée validée du héros d’accueil';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE homepage_content ADD hero_style_config JSON DEFAULT '{}' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE homepage_content DROP hero_style_config');
    }
}
