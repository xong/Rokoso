<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Meetings and polls: answers before a meeting, reminders and reasons for votes, implementation of resolutions.
 */
final class Version20261219011324 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Meeting answers, poll reminders and reasons, resolution progress';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE meeting_response (id INT AUTO_INCREMENT NOT NULL, deputy VARCHAR(120) DEFAULT NULL, updated_at DATETIME NOT NULL, answer VARCHAR(10) NOT NULL, meeting_id INT NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_ADEA262E67433D9CA76ED395 (meeting_id, user_id), INDEX IDX_ADEA262E67433D9C (meeting_id), INDEX IDX_ADEA262EA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE meeting_response ADD CONSTRAINT FK_ADEA262E67433D9C FOREIGN KEY (meeting_id) REFERENCES meeting (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE meeting_response ADD CONSTRAINT FK_ADEA262EA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE calendar_item ADD resolution_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE calendar_item ADD CONSTRAINT FK_4D8DA64A12A1C43A FOREIGN KEY (resolution_id) REFERENCES resolution (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_4D8DA64A12A1C43A ON calendar_item (resolution_id)');
        $this->addSql('ALTER TABLE poll ADD reminded_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE poll_ballot ADD reason VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE resolution ADD progress VARCHAR(20) DEFAULT \'open\' NOT NULL, ADD progress_note VARCHAR(1000) DEFAULT NULL, ADD progress_updated_at DATETIME DEFAULT NULL, ADD follow_up_on DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE meeting_response DROP FOREIGN KEY FK_ADEA262E67433D9C');
        $this->addSql('ALTER TABLE meeting_response DROP FOREIGN KEY FK_ADEA262EA76ED395');
        $this->addSql('DROP TABLE meeting_response');
        $this->addSql('ALTER TABLE calendar_item DROP FOREIGN KEY FK_4D8DA64A12A1C43A');
        $this->addSql('DROP INDEX IDX_4D8DA64A12A1C43A ON calendar_item');
        $this->addSql('ALTER TABLE calendar_item DROP resolution_id');
        $this->addSql('ALTER TABLE poll DROP reminded_at');
        $this->addSql('ALTER TABLE poll_ballot DROP reason');
        $this->addSql('ALTER TABLE resolution DROP progress, DROP progress_note, DROP progress_updated_at, DROP follow_up_on');
    }
}
