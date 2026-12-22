<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Meetings: cancellation and what was announced last; comments and completion on tasks and events';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE meeting ADD announced_starts_at DATETIME DEFAULT NULL, ADD announced_place VARCHAR(511) DEFAULT NULL, ADD cancelled_at DATETIME DEFAULT NULL, ADD cancel_reason VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE comment ADD calendar_item_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE comment ADD CONSTRAINT FK_9474526C70182999 FOREIGN KEY (calendar_item_id) REFERENCES calendar_item (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_9474526C70182999 ON comment (calendar_item_id)');
        $this->addSql('ALTER TABLE calendar_item ADD done_at DATETIME DEFAULT NULL, ADD done_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE calendar_item ADD CONSTRAINT FK_4D8DA64A35AE3EF9 FOREIGN KEY (done_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_4D8DA64A35AE3EF9 ON calendar_item (done_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE calendar_item DROP FOREIGN KEY FK_4D8DA64A35AE3EF9');
        $this->addSql('DROP INDEX IDX_4D8DA64A35AE3EF9 ON calendar_item');
        $this->addSql('ALTER TABLE calendar_item DROP done_at, DROP done_by_id');
        $this->addSql('ALTER TABLE comment DROP FOREIGN KEY FK_9474526C70182999');
        $this->addSql('DROP INDEX IDX_9474526C70182999 ON comment');
        $this->addSql('ALTER TABLE comment DROP calendar_item_id');
        $this->addSql('ALTER TABLE meeting DROP announced_starts_at, DROP announced_place, DROP cancelled_at, DROP cancel_reason');
    }
}
