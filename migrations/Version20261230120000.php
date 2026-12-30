<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rattache les libellés du menu principal aux fiches de page';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE page ADD navigation_label VARCHAR(80) DEFAULT NULL');
        $this->addSql(<<<'SQL'
            INSERT INTO page (uuid, slug, title, summary, content, system_page, status, published_at, created_at, updated_at)
            VALUES ('d3db2813-a870-43b3-84f3-d5a14770b613', 'actualites', 'Actualités',
                'Informations officielles sur les services, publications et évolutions du portail SIG.',
                '', TRUE, 'published', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT (slug) DO NOTHING
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM page WHERE uuid = 'd3db2813-a870-43b3-84f3-d5a14770b613'");
        $this->addSql('ALTER TABLE page DROP navigation_label');
    }
}
