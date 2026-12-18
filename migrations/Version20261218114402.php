<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218114402 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Start page of the account after signing in';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD start_page VARCHAR(40) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP start_page');
    }
}
