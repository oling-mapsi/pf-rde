<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260811170500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les reglages avances de personnalisation du hero d accueil.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE homepage_content ADD hero_background_color VARCHAR(32) DEFAULT NULL, ADD hero_background_use_gradient BOOLEAN DEFAULT FALSE NOT NULL, ADD hero_background_gradient_from_color VARCHAR(32) DEFAULT NULL, ADD hero_background_gradient_via_color VARCHAR(32) DEFAULT NULL, ADD hero_background_gradient_to_color VARCHAR(32) DEFAULT NULL, ADD hero_background_gradient_angle VARCHAR(16) DEFAULT NULL, ADD hero_eyebrow_color VARCHAR(32) DEFAULT NULL, ADD hero_title_stroke_enabled BOOLEAN DEFAULT TRUE NOT NULL, ADD hero_title_stroke_color VARCHAR(32) DEFAULT NULL, ADD hero_title_stroke_width VARCHAR(16) DEFAULT NULL, ADD hero_title_stroke_opacity VARCHAR(16) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE homepage_content DROP hero_background_color, DROP hero_background_use_gradient, DROP hero_background_gradient_from_color, DROP hero_background_gradient_via_color, DROP hero_background_gradient_to_color, DROP hero_background_gradient_angle, DROP hero_eyebrow_color, DROP hero_title_stroke_enabled, DROP hero_title_stroke_color, DROP hero_title_stroke_width, DROP hero_title_stroke_opacity');
    }
}
