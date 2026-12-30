<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230233000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mémorise la première consultation des demandes internes et externes.';
    }

    public function up(Schema $schema): void
    {
        foreach (['agent_request' => 'agent_request_id', 'external_resource_request' => 'external_request_id'] as $table => $requestColumn) {
            $this->addSql("ALTER TABLE $table ADD opened BOOLEAN DEFAULT FALSE NOT NULL");
            $this->addSql(<<<SQL
                UPDATE $table AS r
                SET opened = TRUE
                WHERE r.status <> 'submitted'
                    OR r.assigned_to_id IS NOT NULL
                    OR r.internal_comment IS NOT NULL
                    OR r.response_message IS NOT NULL
                    OR r.response_map_url IS NOT NULL
                    OR r.response_data_url IS NOT NULL
                    OR r.response_additional_information IS NOT NULL
                    OR EXISTS (SELECT 1 FROM request_response_file f WHERE f.$requestColumn = r.id)
                SQL);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE agent_request DROP opened');
        $this->addSql('ALTER TABLE external_resource_request DROP opened');
    }
}
