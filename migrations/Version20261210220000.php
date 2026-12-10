<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add local CAPTCHA, persistent rate limits, and expiring account recovery tokens';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD email_verification_token_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD password_reset_token_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD password_reset_token_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql("CREATE TABLE security_settings (id SERIAL NOT NULL, uuid UUID NOT NULL, captcha_enabled BOOLEAN DEFAULT TRUE NOT NULL, rate_limit_enabled BOOLEAN DEFAULT TRUE NOT NULL, captcha_ttl_seconds INT DEFAULT 900 NOT NULL, rate_limit_window_minutes INT DEFAULT 15 NOT NULL, contact_limit INT DEFAULT 5 NOT NULL, public_request_limit INT DEFAULT 5 NOT NULL, authenticated_request_limit INT DEFAULT 20 NOT NULL, registration_limit INT DEFAULT 3 NOT NULL, account_action_limit INT DEFAULT 3 NOT NULL, login_limit INT DEFAULT 5 NOT NULL, activation_ttl_hours INT DEFAULT 24 NOT NULL, password_reset_ttl_minutes INT DEFAULT 60 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))");
        $this->addSql('CREATE UNIQUE INDEX UNIQ_SECURITY_SETTINGS_UUID ON security_settings (uuid)');
        $this->addSql('CREATE TABLE captcha_challenge (id SERIAL NOT NULL, uuid UUID NOT NULL, scope VARCHAR(64) NOT NULL, session_hash VARCHAR(64) NOT NULL, salt VARCHAR(64) NOT NULL, difficulty SMALLINT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, consumed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, consumed_submission_hash VARCHAR(64) DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CAPTCHA_CHALLENGE_UUID ON captcha_challenge (uuid)');
        $this->addSql('CREATE INDEX idx_captcha_expires ON captcha_challenge (expires_at)');
        $this->addSql('CREATE TABLE security_rate_limit (limiter_key VARCHAR(64) NOT NULL, scope VARCHAR(64) NOT NULL, hits INT NOT NULL, window_expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(limiter_key))');
        $this->addSql('CREATE INDEX idx_security_rate_limit_expires ON security_rate_limit (window_expires_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE security_rate_limit');
        $this->addSql('DROP TABLE captcha_challenge');
        $this->addSql('DROP TABLE security_settings');
        $this->addSql('ALTER TABLE app_user DROP email_verification_token_expires_at');
        $this->addSql('ALTER TABLE app_user DROP password_reset_token_hash');
        $this->addSql('ALTER TABLE app_user DROP password_reset_token_expires_at');
    }
}
