<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add traceable request workflow, private response files and secure public delivery';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE agent_request ADD closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE agent_request ADD response_message TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE agent_request ADD response_map_url VARCHAR(2048) DEFAULT NULL');
        $this->addSql('ALTER TABLE agent_request ADD response_data_url VARCHAR(2048) DEFAULT NULL');
        $this->addSql('ALTER TABLE agent_request ADD response_additional_information TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE agent_request ADD internal_comment TEXT DEFAULT NULL');

        $this->addSql('ALTER TABLE external_resource_request ADD assigned_to_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE external_resource_request ADD closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE external_resource_request ADD response_message TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE external_resource_request ADD response_map_url VARCHAR(2048) DEFAULT NULL');
        $this->addSql('ALTER TABLE external_resource_request ADD response_data_url VARCHAR(2048) DEFAULT NULL');
        $this->addSql('ALTER TABLE external_resource_request ADD response_additional_information TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE external_resource_request ADD internal_comment TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE external_resource_request ADD delivery_token_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE external_resource_request ADD delivery_token_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE external_resource_request ADD delivery_revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_external_request_assigned_to ON external_resource_request (assigned_to_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_external_delivery_token_hash ON external_resource_request (delivery_token_hash) WHERE delivery_token_hash IS NOT NULL');
        $this->addSql('ALTER TABLE external_resource_request ADD CONSTRAINT fk_external_request_assigned_to FOREIGN KEY (assigned_to_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('ALTER TABLE security_settings ADD public_delivery_ttl_hours INT DEFAULT 168 NOT NULL');

        $this->addSql('CREATE TABLE request_response_file (id SERIAL NOT NULL, agent_request_id INT DEFAULT NULL, external_request_id INT DEFAULT NULL, uploaded_by_id INT DEFAULT NULL, uuid UUID NOT NULL, original_name VARCHAR(255) NOT NULL, storage_path VARCHAR(255) NOT NULL, mime_type VARCHAR(120) NOT NULL, size_bytes BIGINT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id), CONSTRAINT chk_response_file_request CHECK ((agent_request_id IS NOT NULL)::int + (external_request_id IS NOT NULL)::int = 1))');
        $this->addSql('CREATE UNIQUE INDEX uniq_request_response_file_uuid ON request_response_file (uuid)');
        $this->addSql('CREATE INDEX idx_response_file_agent ON request_response_file (agent_request_id)');
        $this->addSql('CREATE INDEX idx_response_file_external ON request_response_file (external_request_id)');
        $this->addSql('CREATE INDEX idx_response_file_uploader ON request_response_file (uploaded_by_id)');
        $this->addSql('ALTER TABLE request_response_file ADD CONSTRAINT fk_response_file_agent FOREIGN KEY (agent_request_id) REFERENCES agent_request (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE request_response_file ADD CONSTRAINT fk_response_file_external FOREIGN KEY (external_request_id) REFERENCES external_resource_request (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE request_response_file ADD CONSTRAINT fk_response_file_uploader FOREIGN KEY (uploaded_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('CREATE TABLE request_status_history (id SERIAL NOT NULL, agent_request_id INT DEFAULT NULL, external_request_id INT DEFAULT NULL, changed_by_id INT DEFAULT NULL, uuid UUID NOT NULL, from_status VARCHAR(32) DEFAULT NULL, to_status VARCHAR(32) NOT NULL, changed_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id), CONSTRAINT chk_status_history_request CHECK ((agent_request_id IS NOT NULL)::int + (external_request_id IS NOT NULL)::int = 1))');
        $this->addSql('CREATE UNIQUE INDEX uniq_request_status_history_uuid ON request_status_history (uuid)');
        $this->addSql('CREATE INDEX idx_status_history_agent ON request_status_history (agent_request_id, changed_at)');
        $this->addSql('CREATE INDEX idx_status_history_external ON request_status_history (external_request_id, changed_at)');
        $this->addSql('CREATE INDEX idx_status_history_actor ON request_status_history (changed_by_id)');
        $this->addSql('ALTER TABLE request_status_history ADD CONSTRAINT fk_status_history_agent FOREIGN KEY (agent_request_id) REFERENCES agent_request (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE request_status_history ADD CONSTRAINT fk_status_history_external FOREIGN KEY (external_request_id) REFERENCES external_resource_request (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE request_status_history ADD CONSTRAINT fk_status_history_actor FOREIGN KEY (changed_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE request_status_history');
        $this->addSql('DROP TABLE request_response_file');
        $this->addSql('ALTER TABLE security_settings DROP public_delivery_ttl_hours');
        $this->addSql('ALTER TABLE external_resource_request DROP CONSTRAINT fk_external_request_assigned_to');
        $this->addSql('DROP INDEX idx_external_request_assigned_to');
        $this->addSql('DROP INDEX uniq_external_delivery_token_hash');
        $this->addSql('ALTER TABLE external_resource_request DROP assigned_to_id');
        $this->addSql('ALTER TABLE external_resource_request DROP closed_at');
        $this->addSql('ALTER TABLE external_resource_request DROP response_message');
        $this->addSql('ALTER TABLE external_resource_request DROP response_map_url');
        $this->addSql('ALTER TABLE external_resource_request DROP response_data_url');
        $this->addSql('ALTER TABLE external_resource_request DROP response_additional_information');
        $this->addSql('ALTER TABLE external_resource_request DROP internal_comment');
        $this->addSql('ALTER TABLE external_resource_request DROP delivery_token_hash');
        $this->addSql('ALTER TABLE external_resource_request DROP delivery_token_expires_at');
        $this->addSql('ALTER TABLE external_resource_request DROP delivery_revoked_at');
        $this->addSql('ALTER TABLE agent_request DROP closed_at');
        $this->addSql('ALTER TABLE agent_request DROP response_message');
        $this->addSql('ALTER TABLE agent_request DROP response_map_url');
        $this->addSql('ALTER TABLE agent_request DROP response_data_url');
        $this->addSql('ALTER TABLE agent_request DROP response_additional_information');
        $this->addSql('ALTER TABLE agent_request DROP internal_comment');
    }
}
