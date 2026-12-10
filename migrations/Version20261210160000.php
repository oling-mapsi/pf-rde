<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add atomic server-side guard for user form submissions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE form_submission_guard (scope VARCHAR(64) NOT NULL, token VARCHAR(36) NOT NULL, status VARCHAR(16) NOT NULL, result_reference VARCHAR(120) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(scope, token))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE form_submission_guard');
    }
}
