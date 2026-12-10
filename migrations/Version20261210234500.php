<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210234500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Restore hero top spacing and disable the theme backdrop independently';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE homepage_content SET hero_style_config = (COALESCE(hero_style_config, '{}')::jsonb || jsonb_build_object('paddingTop', '40px', 'themePanelEnabled', false, 'themePanelBlur', '3px'))::json WHERE status = 'published'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE homepage_content SET hero_style_config = jsonb_set(COALESCE(hero_style_config, '{}')::jsonb - 'themePanelEnabled' - 'themePanelBlur', '{paddingTop}', to_jsonb('calc(var(--spacing-5) + var(--site-header-height))'::text), true)::json WHERE status = 'published'");
    }
}
