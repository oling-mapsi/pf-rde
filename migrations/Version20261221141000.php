<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221141000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Wire the existing road-network demo entries and replace the demo orthophoto URL with the IGN service';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE data_source
            SET source_url = 'https://data.geopf.fr/wms-r/wms',
                metadata = (COALESCE(metadata::jsonb, '{}'::jsonb) || '{"mapAttribution":"© IGN / Géoplateforme"}'::jsonb)::json
            WHERE slug = 'source-service-wms-orthophoto'
              AND source_url = 'https://services.rdg.local/wms/orthophoto'
              AND source_type = 'wms' AND visibility_scope = 'public'
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO catalog_attachment (entry_id, source_id, usage, layer_name, position, visible_by_default)
            SELECT entry.id, source.id, pilot.usage, pilot.layer_name, pilot.position, false
            FROM (VALUES
                ('source-reseau-routier-principal', 'source-fichier-csv-comptages-2026', 'download', '', 10),
                ('source-reseau-routier-principal', 'source-visualisation-reseau', 'link', '', 20),
                ('source-visualisation-reseau', 'source-carte-statique-reseau-a3', 'download', '', 10),
                ('source-visualisation-reseau', 'source-fichier-csv-comptages-2026', 'download', '', 20),
                ('source-visualisation-reseau', 'source-service-wms-orthophoto', 'layer', 'ORTHOIMAGERY.ORTHOPHOTOS', 30)
            ) AS pilot(entry_slug, source_slug, usage, layer_name, position)
            JOIN data_source entry ON entry.slug = pilot.entry_slug
            JOIN data_source source ON source.slug = pilot.source_slug
            WHERE pilot.usage <> 'layer' OR (
                entry.linked_interactive_map_id IS NOT NULL AND source.source_url = 'https://data.geopf.fr/wms-r/wms'
            )
            ON CONFLICT DO NOTHING
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DELETE FROM catalog_attachment AS attachment
            USING data_source AS entry, data_source AS source
            WHERE attachment.entry_id = entry.id AND attachment.source_id = source.id
              AND (entry.slug, source.slug, attachment.usage, attachment.layer_name) IN (
                ('source-reseau-routier-principal', 'source-fichier-csv-comptages-2026', 'download', ''),
                ('source-reseau-routier-principal', 'source-visualisation-reseau', 'link', ''),
                ('source-visualisation-reseau', 'source-carte-statique-reseau-a3', 'download', ''),
                ('source-visualisation-reseau', 'source-fichier-csv-comptages-2026', 'download', ''),
                ('source-visualisation-reseau', 'source-service-wms-orthophoto', 'layer', 'ORTHOIMAGERY.ORTHOPHOTOS')
              )
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE data_source
            SET source_url = 'https://services.rdg.local/wms/orthophoto',
                metadata = (metadata::jsonb - 'mapAttribution')::json
            WHERE slug = 'source-service-wms-orthophoto'
              AND source_url = 'https://data.geopf.fr/wms-r/wms'
              AND metadata->>'mapAttribution' = '© IGN / Géoplateforme'
            SQL);
    }
}
