<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222193000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Publish the R12A immersive homepage and set vector icons on the existing map themes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE homepage_content AS home
            SET hero_title = 'Portail SIG Routes de Guadeloupe',
                hero_baseline = 'Une plateforme numérique d’information routière qui permet aux usagers de consulter, de partager et de valoriser facilement les données et les cartographies du territoire.',
                hero_search_button_background_color = '#09553D',
                hero_search_button_color = '#FFFFFF',
                hero_style_config = (home.hero_style_config::jsonb || jsonb_build_object(
                    'r12aPrevious', jsonb_build_object(
                        'title', home.hero_title,
                        'baseline', home.hero_baseline,
                        'searchButton', home.hero_search_button_background_color,
                        'searchButtonInk', home.hero_search_button_color,
                        'composition', home.hero_style_config::jsonb->'composition',
                        'panorama', home.hero_style_config::jsonb->'panorama',
                        'ctaEnabled', home.hero_style_config::jsonb->'ctaEnabled'
                    ),
                    'composition', 'panorama',
                    'ctaEnabled', false,
                    'panorama', COALESCE(home.hero_style_config::jsonb->'panorama', '{}') || '{
                        "layout": "immersive",
                        "eyebrowVisible": false,
                        "primaryImage": "/images/hero-route-foret-rdg.webp",
                        "primaryAlt": "",
                        "primaryPosition": "50% 49%",
                        "primaryPositionMobile": "87% center",
                        "primaryZoom": "1",
                        "transitionWidth": "27",
                        "transitionOpacity": "0.96",
                        "backgroundColor": "#032824",
                        "titleColor": "#FF812E",
                        "titleSize": "clamp(2rem, 3.83vw, 4.35rem)",
                        "titleWeight": "800",
                        "baselineColor": "#FFFFFF",
                        "baselineSize": "clamp(1.05rem, 1.49vw, 1.62rem)",
                        "baselineLineHeight": "1.31",
                        "baselineWeight": "400",
                        "editorialWidth": "min(58rem, 62vw)",
                        "editorialAlign": "left",
                        "editorialGap": "clamp(.85rem, 1.15vw, 1.2rem)",
                        "paddingInline": "clamp(1.125rem, 5.55vw, 6.1rem)",
                        "paddingTop": "clamp(2rem, 3.72vw, 4.5rem)",
                        "paddingBottom": "clamp(1.25rem, 1.72vw, 2.2rem)",
                        "minHeight": "clamp(43rem, 51.3vw, 61rem)",
                        "searchEnabled": true,
                        "searchWidth": "min(66.2vw, 76rem)",
                        "searchHeight": "clamp(3.55rem, 4vw, 4.35rem)",
                        "searchAlign": "start",
                        "searchOverlap": "0px",
                        "searchGap": "clamp(1.5rem, 2.75vw, 3.25rem)",
                        "searchBackground": "#FFFFFF",
                        "searchColor": "#172133",
                        "searchBorder": "#FFFFFF",
                        "searchRadius": "999px",
                        "searchShadow": "none",
                        "themesEnabled": true,
                        "themeWidth": "min(70.25vw, 83rem)",
                        "themeColumns": 4,
                        "themeColumnsTablet": 3,
                        "themeColumnsMobile": 2,
                        "themeHeight": "clamp(4.5rem, 5.625vw, 6.2rem)",
                        "themeBackground": "#EDF1EF",
                        "themeColumnGap": "clamp(.58rem, .96vw, 1.125rem)",
                        "themeRowGap": "clamp(.58rem, .96vw, 1.125rem)",
                        "themePadding": ".7rem 1.125rem",
                        "themeRadius": "1rem",
                        "iconSize": "clamp(2.55rem, 3.95vw, 4.4rem)",
                        "iconRadius": "1rem",
                        "labelSize": "clamp(.95rem, 1.16vw, 1.28rem)",
                        "labelColor": "#0B141B",
                        "themeBorderColor": "#FFFFFF",
                        "themeBorderWidth": "1px",
                        "themeHoverBackground": "#FFFFFF",
                        "themeHoverBorder": "#0D654F",
                        "federWidth": "clamp(6.75rem, 12.35vw, 13.5rem)",
                        "federTop": "clamp(.8rem, 2.8vw, 3rem)",
                        "federRight": "clamp(.85rem, 1.35vw, 1.7rem)"
                    }'::jsonb
                ))::json
            WHERE home.id = (
                SELECT id FROM homepage_content WHERE status = 'published'
                ORDER BY published_at DESC, updated_at DESC LIMIT 1
            ) AND (home.hero_style_config::jsonb->'r12aPrevious') IS NULL
            SQL);

        $this->addSql(<<<'SQL'
            UPDATE taxonomy_term AS term
            SET metadata = (COALESCE(term.metadata::jsonb, '{}') || jsonb_build_object(
                'r12aPrevious', jsonb_build_object(
                    'iconKey', term.metadata::jsonb->'iconKey',
                    'colorHex', term.metadata::jsonb->'colorHex',
                    'position', term.metadata::jsonb->'position'
                ),
                'iconKey', changes.icon, 'colorHex', changes.color, 'position', changes.position
            ))::json
            FROM (VALUES
                ('chaussees-et-accotements', 'route', '#FC5000', 10),
                ('circulation', 'car', '#238B41', 20),
                ('mobilite', 'bus', '#1FAADB', 30),
                ('ouvrages-art', 'bridge', '#0E376F', 40),
                ('patrimoine', 'clipboard', '#D26927', 50),
                ('equipements-securite', 'barrier', '#A1A406', 60),
                ('dependances-vertes-bleues', 'leaf', '#15724E', 70),
                ('securite-routiere', 'alert', '#117C9D', 80),
                ('circulation-routiere', 'traffic', '#FBD002', 90),
                ('milieu-environnant', 'trees', '#694DB2', 100),
                ('territoire', 'map', '#8B9117', 110),
                ('referentiels-croises', 'layers', '#1765D2', 120)
            ) AS changes(slug, icon, color, position)
            WHERE term.taxonomy = 'map_theme'
              AND term.slug = changes.slug
              AND (term.metadata::jsonb->'r12aPrevious') IS NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE homepage_content
            SET hero_title = hero_style_config::jsonb->'r12aPrevious'->>'title',
                hero_baseline = hero_style_config::jsonb->'r12aPrevious'->>'baseline',
                hero_search_button_background_color = hero_style_config::jsonb->'r12aPrevious'->>'searchButton',
                hero_search_button_color = hero_style_config::jsonb->'r12aPrevious'->>'searchButtonInk',
                hero_style_config = (hero_style_config::jsonb - ARRAY['r12aPrevious', 'composition', 'panorama', 'ctaEnabled']
                    || jsonb_strip_nulls(jsonb_build_object(
                        'composition', hero_style_config::jsonb->'r12aPrevious'->'composition',
                        'panorama', hero_style_config::jsonb->'r12aPrevious'->'panorama',
                        'ctaEnabled', hero_style_config::jsonb->'r12aPrevious'->'ctaEnabled'
                    )))::json
            WHERE (hero_style_config::jsonb->'r12aPrevious') IS NOT NULL
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE taxonomy_term
            SET metadata = (metadata::jsonb - ARRAY['r12aPrevious', 'iconKey', 'colorHex', 'position']
                || jsonb_strip_nulls(metadata::jsonb->'r12aPrevious'))::json
            WHERE taxonomy = 'map_theme' AND (metadata::jsonb->'r12aPrevious') IS NOT NULL
            SQL);
    }
}
