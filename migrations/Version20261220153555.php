<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Personal menu layout and guided tour (menu by use).
 */
final class Version20261220153555 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Personal menu layout and guided tour';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD nav_layout JSON DEFAULT NULL, ADD tour_done_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP nav_layout, DROP tour_done_at');
    }
}
