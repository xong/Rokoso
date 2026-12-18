<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218214710 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Picture of forum profiles';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_member ADD avatar VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_member DROP avatar');
    }
}
