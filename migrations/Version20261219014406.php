<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Taking the internal forum over into the forum of the public page: old ids for redirects, merge time.
 */
final class Version20261219014406 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Internal forum merged into the community forum';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_category ADD legacy_board_id INT DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_F40ADCE6F45EAAE5 ON community_category (legacy_board_id)');
        $this->addSql('ALTER TABLE community_topic ADD legacy_topic_id INT DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_E630A45FCE7DD5D ON community_topic (legacy_topic_id)');
        $this->addSql('ALTER TABLE organization ADD forum_merged_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_F40ADCE6F45EAAE5 ON community_category');
        $this->addSql('ALTER TABLE community_category DROP legacy_board_id');
        $this->addSql('DROP INDEX UNIQ_E630A45FCE7DD5D ON community_topic');
        $this->addSql('ALTER TABLE community_topic DROP legacy_topic_id');
        $this->addSql('ALTER TABLE organization DROP forum_merged_at');
    }
}
