<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Configure the response delay shown in request acknowledgements after business approval.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mail_settings ADD request_response_delay_hours INT DEFAULT 72 NOT NULL');
        $this->addSql('ALTER TABLE mail_settings ADD request_response_delay_visible BOOLEAN DEFAULT FALSE NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mail_settings DROP request_response_delay_hours');
        $this->addSql('ALTER TABLE mail_settings DROP request_response_delay_visible');
    }
}
