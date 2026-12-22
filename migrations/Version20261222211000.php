<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222211000 extends AbstractMigration
{
    private const PREVIOUS = [
        'themeWidth' => 'min(70.25vw, 83rem)',
        'themeHeight' => 'clamp(4.5rem, 5.625vw, 6.2rem)',
        'themePadding' => '.7rem 1.125rem',
    ];

    private const COMPACT = [
        'themeWidth' => 'min(67vw, 79rem)',
        'themeHeight' => 'clamp(4.2rem, 5.2vw, 5.7rem)',
        'themePadding' => '.45rem .8rem .45rem .7rem',
    ];

    public function getDescription(): string
    {
        return 'Resserre les tuiles des thèmes cartothèque du héros immersif publié';
    }

    public function up(Schema $schema): void
    {
        $this->updateThemeSettings(self::PREVIOUS, self::COMPACT);
    }

    public function down(Schema $schema): void
    {
        $this->updateThemeSettings(self::COMPACT, self::PREVIOUS);
    }

    private function updateThemeSettings(array $expected, array $settings): void
    {
        $this->addSql(<<<'SQL'
            UPDATE homepage_content
            SET hero_style_config = jsonb_set(
                hero_style_config::jsonb,
                '{panorama}',
                (hero_style_config::jsonb->'panorama') || CAST(:settings AS jsonb)
            )::json
            WHERE id = (
                SELECT id FROM homepage_content
                WHERE status = 'published'
                ORDER BY published_at DESC, updated_at DESC
                LIMIT 1
            )
                AND hero_style_config->>'composition' = 'panorama'
                AND (hero_style_config::jsonb->'panorama') @> CAST(:expected AS jsonb)
            SQL, [
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                'expected' => json_encode($expected + ['layout' => 'immersive'], JSON_THROW_ON_ERROR),
            ]);
    }
}
