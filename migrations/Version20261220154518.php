<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Elections: run-off, lot and eligible count for the protocol.
 */
final class Version20261220154518 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Elections: run-off, lot, eligible count';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE poll ADD lot_winners JSON DEFAULT NULL, ADD lot_drawn_at DATETIME DEFAULT NULL, ADD eligible_count INT DEFAULT NULL, ADD runoff_id INT DEFAULT NULL, ADD lot_drawn_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE poll ADD CONSTRAINT FK_84BCFA456FF8DC2E FOREIGN KEY (runoff_id) REFERENCES poll (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE poll ADD CONSTRAINT FK_84BCFA458B5BE0A2 FOREIGN KEY (lot_drawn_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_84BCFA456FF8DC2E ON poll (runoff_id)');
        $this->addSql('CREATE INDEX IDX_84BCFA458B5BE0A2 ON poll (lot_drawn_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE poll DROP FOREIGN KEY FK_84BCFA456FF8DC2E');
        $this->addSql('ALTER TABLE poll DROP FOREIGN KEY FK_84BCFA458B5BE0A2');
        $this->addSql('DROP INDEX UNIQ_84BCFA456FF8DC2E ON poll');
        $this->addSql('DROP INDEX IDX_84BCFA458B5BE0A2 ON poll');
        $this->addSql('ALTER TABLE poll DROP lot_winners, DROP lot_drawn_at, DROP eligible_count, DROP runoff_id, DROP lot_drawn_by_id');
    }
}
