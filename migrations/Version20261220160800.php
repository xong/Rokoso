<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Absence of a member with a deputy per organization.
 */
final class Version20261220160800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Absence and deputies';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD away_until DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE membership ADD deputy_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE membership ADD CONSTRAINT FK_86FFD2854B6F93BB FOREIGN KEY (deputy_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_86FFD2854B6F93BB ON membership (deputy_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP away_until');
        $this->addSql('ALTER TABLE membership DROP FOREIGN KEY FK_86FFD2854B6F93BB');
        $this->addSql('DROP INDEX IDX_86FFD2854B6F93BB ON membership');
        $this->addSql('ALTER TABLE membership DROP deputy_id');
    }
}
