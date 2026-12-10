<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add administrable mail settings and persistent notification outbox';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE mail_settings (id SERIAL NOT NULL, uuid UUID NOT NULL, enabled BOOLEAN DEFAULT TRUE NOT NULL, from_email VARCHAR(180) DEFAULT NULL, from_name VARCHAR(180) DEFAULT NULL, reply_to_email VARCHAR(180) DEFAULT NULL, sig_recipients TEXT DEFAULT NULL, public_request_recipients TEXT DEFAULT NULL, agent_request_recipients TEXT DEFAULT NULL, partner_request_recipients TEXT DEFAULT NULL, contact_recipients TEXT DEFAULT NULL, admin_recipients TEXT DEFAULT NULL, contact_acknowledgement_enabled BOOLEAN DEFAULT TRUE NOT NULL, request_acknowledgements_enabled BOOLEAN DEFAULT TRUE NOT NULL, service_notifications_enabled BOOLEAN DEFAULT TRUE NOT NULL, status_notifications_enabled BOOLEAN DEFAULT TRUE NOT NULL, registration_admin_notification_enabled BOOLEAN DEFAULT FALSE NOT NULL, last_connection_test_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_connection_test_status VARCHAR(16) DEFAULT NULL, last_connection_test_error TEXT DEFAULT NULL, last_email_test_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_email_test_status VARCHAR(16) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))");
        $this->addSql('CREATE UNIQUE INDEX UNIQ_MAIL_SETTINGS_UUID ON mail_settings (uuid)');
        $this->addSql("CREATE TABLE mail_notification (id SERIAL NOT NULL, uuid UUID NOT NULL, idempotency_key VARCHAR(64) NOT NULL, event_type VARCHAR(80) NOT NULL, resource_type VARCHAR(80) DEFAULT NULL, resource_id VARCHAR(80) DEFAULT NULL, business_reference VARCHAR(120) DEFAULT NULL, recipient_email VARCHAR(180) NOT NULL, recipient_name VARCHAR(180) DEFAULT NULL, subject VARCHAR(255) NOT NULL, status VARCHAR(16) NOT NULL, attempts INT DEFAULT 0 NOT NULL, last_attempt_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, accepted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_error TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))");
        $this->addSql('CREATE UNIQUE INDEX UNIQ_MAIL_NOTIFICATION_UUID ON mail_notification (uuid)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_MAIL_NOTIFICATION_IDEMPOTENCY ON mail_notification (idempotency_key)');
        $this->addSql('CREATE INDEX idx_mail_notification_status ON mail_notification (status, created_at)');
        $this->addSql('CREATE INDEX idx_mail_notification_event ON mail_notification (event_type)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mail_notification');
        $this->addSql('DROP TABLE mail_settings');
    }
}
