<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Elections (seats, abstention as an option) and rankings as kinds of polls.
 */
final class Version20261219013931 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Poll seats and abstention option for elections';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE poll ADD seats INT DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE poll_option ADD abstention TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE poll DROP seats');
        $this->addSql('ALTER TABLE poll_option DROP abstention');
    }
}
