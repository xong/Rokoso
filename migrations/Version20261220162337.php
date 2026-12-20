<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Two-factor login required per organization.
 */
final class Version20261220162337 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Two-factor policy of organizations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE organization ADD two_factor_policy VARCHAR(10) DEFAULT \'off\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE organization DROP two_factor_policy');
    }
}
