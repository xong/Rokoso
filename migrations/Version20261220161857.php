<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sign-ups ("Wer macht mit?") with a maximum per option, points polls with a budget.
 */
final class Version20261220161857 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sign-up and points polls';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE poll ADD points INT DEFAULT 10 NOT NULL');
        $this->addSql('ALTER TABLE poll_option ADD capacity INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE poll DROP points');
        $this->addSql('ALTER TABLE poll_option DROP capacity');
    }
}
