<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Agenda items: postponed to the next meeting and where an item was taken over from';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE agenda_item ADD postponed TINYINT(1) DEFAULT 0 NOT NULL, ADD carry_dropped TINYINT(1) DEFAULT 0 NOT NULL, ADD carried_from_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE agenda_item ADD CONSTRAINT FK_223E876EF3E7C4B8 FOREIGN KEY (carried_from_id) REFERENCES agenda_item (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_223E876EF3E7C4B8 ON agenda_item (carried_from_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE agenda_item DROP FOREIGN KEY FK_223E876EF3E7C4B8');
        $this->addSql('DROP INDEX IDX_223E876EF3E7C4B8 ON agenda_item');
        $this->addSql('ALTER TABLE agenda_item DROP postponed, DROP carry_dropped, DROP carried_from_id');
    }
}
