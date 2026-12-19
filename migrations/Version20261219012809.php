<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Joining by link with approval, election results reported by facilities on the public page.
 */
final class Version20261219012809 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Join link and join requests, election result reports from facilities';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE facility_report (id INT AUTO_INCREMENT NOT NULL, representative JSON NOT NULL, deputy JSON DEFAULT NULL, elected_on DATE NOT NULL, reporter_name VARCHAR(120) NOT NULL, reporter_email VARCHAR(180) NOT NULL, note VARCHAR(1000) DEFAULT NULL, created_at DATETIME NOT NULL, processed_at DATETIME DEFAULT NULL, accepted TINYINT NOT NULL, facility_id INT NOT NULL, INDEX IDX_691B60FEDD164B14 (processed_at), INDEX IDX_691B60FEA7014910 (facility_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE join_request (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, note VARCHAR(300) DEFAULT NULL, organization_id INT NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_E932E4FF32C8A3DEA76ED395 (organization_id, user_id), INDEX IDX_E932E4FF32C8A3DE (organization_id), INDEX IDX_E932E4FFA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE facility_report ADD CONSTRAINT FK_691B60FEA7014910 FOREIGN KEY (facility_id) REFERENCES facility (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE join_request ADD CONSTRAINT FK_E932E4FF32C8A3DE FOREIGN KEY (organization_id) REFERENCES organization (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE join_request ADD CONSTRAINT FK_E932E4FFA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE organization ADD join_token VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C1EE637CD675D296 ON organization (join_token)');
        $this->addSql('ALTER TABLE public_settings ADD report_enabled TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE facility_report DROP FOREIGN KEY FK_691B60FEA7014910');
        $this->addSql('ALTER TABLE join_request DROP FOREIGN KEY FK_E932E4FF32C8A3DE');
        $this->addSql('ALTER TABLE join_request DROP FOREIGN KEY FK_E932E4FFA76ED395');
        $this->addSql('DROP TABLE facility_report');
        $this->addSql('DROP TABLE join_request');
        $this->addSql('DROP INDEX UNIQ_C1EE637CD675D296 ON organization');
        $this->addSql('ALTER TABLE organization DROP join_token');
        $this->addSql('ALTER TABLE public_settings DROP report_enabled');
    }
}
