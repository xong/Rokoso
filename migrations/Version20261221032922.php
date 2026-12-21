<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221032922 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Polls: required reason for "No", templates';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE poll ADD reason_for_no TINYINT DEFAULT 0 NOT NULL, ADD template TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE poll DROP reason_for_no, DROP template');
    }
}
