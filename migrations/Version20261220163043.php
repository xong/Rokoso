<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Language of a forum profile for its notifications.
 */
final class Version20261220163043 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Locale of forum profiles';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_member ADD locale VARCHAR(5) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_member DROP locale');
    }
}
