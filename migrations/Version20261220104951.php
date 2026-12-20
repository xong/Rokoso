<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Internal forum topics keep polls, tasks and projects; links of organizations merged before are moved over
 * (same as InternalForumMerger::relink()).
 */
final class Version20261220104951 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Polls, tasks and projects on internal forum topics; relink already merged internal forums';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE calendar_item ADD source_community_topic_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE calendar_item ADD CONSTRAINT FK_4D8DA64A67490E84 FOREIGN KEY (source_community_topic_id) REFERENCES community_topic (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_4D8DA64A67490E84 ON calendar_item (source_community_topic_id)');
        $this->addSql('ALTER TABLE community_topic ADD project_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE community_topic ADD CONSTRAINT FK_E630A45F166D1F9C FOREIGN KEY (project_id) REFERENCES project (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_E630A45F166D1F9C ON community_topic (project_id)');
        $this->addSql('ALTER TABLE poll ADD community_topic_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE poll ADD CONSTRAINT FK_84BCFA45ED13E51A FOREIGN KEY (community_topic_id) REFERENCES community_topic (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_84BCFA45ED13E51A ON poll (community_topic_id)');

        // forums taken over before: move polls, tasks, projects, watching and "Gemerkt" to the new topics
        $this->addSql('UPDATE poll p JOIN community_topic ct ON ct.legacy_topic_id = p.topic_id SET p.community_topic_id = ct.id WHERE p.community_topic_id IS NULL');
        $this->addSql('UPDATE calendar_item i JOIN community_topic ct ON ct.legacy_topic_id = i.source_topic_id SET i.source_community_topic_id = ct.id WHERE i.source_community_topic_id IS NULL');
        $this->addSql('UPDATE community_topic ct JOIN forum_topic ft ON ft.id = ct.legacy_topic_id JOIN forum_board fb ON fb.id = ft.board_id SET ct.project_id = COALESCE(ft.project_id, fb.project_id) WHERE ct.project_id IS NULL');
        $this->addSql("INSERT INTO community_topic_user (topic_id, member_id, last_read, level)
            SELECT ct.id, cm.id, 0, 'watching' FROM watch w
            JOIN community_topic ct ON ct.legacy_topic_id = w.topic_id
            JOIN community_category cc ON cc.id = ct.category_id
            JOIN community_member cm ON cm.user_id = w.user_id AND cm.organization_id = cc.organization_id AND cm.deleted_at IS NULL
            ON DUPLICATE KEY UPDATE level = 'watching'");
        $this->addSql('DELETE w FROM watch w JOIN community_topic ct ON ct.legacy_topic_id = w.topic_id');
        $this->addSql('INSERT IGNORE INTO community_bookmark (created_at, post_id, member_id)
            SELECT s.created_at, cp.id, cm.id FROM shelf_item s
            JOIN community_topic ct ON ct.legacy_topic_id = s.topic_id
            JOIN community_post cp ON cp.topic_id = ct.id AND cp.number = 1
            JOIN community_category cc ON cc.id = ct.category_id
            JOIN community_member cm ON cm.user_id = s.owner_id AND cm.organization_id = cc.organization_id AND cm.deleted_at IS NULL');
        $this->addSql('DELETE s FROM shelf_item s JOIN community_topic ct ON ct.legacy_topic_id = s.topic_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE calendar_item DROP FOREIGN KEY FK_4D8DA64A67490E84');
        $this->addSql('DROP INDEX IDX_4D8DA64A67490E84 ON calendar_item');
        $this->addSql('ALTER TABLE calendar_item DROP source_community_topic_id');
        $this->addSql('ALTER TABLE community_topic DROP FOREIGN KEY FK_E630A45F166D1F9C');
        $this->addSql('DROP INDEX IDX_E630A45F166D1F9C ON community_topic');
        $this->addSql('ALTER TABLE community_topic DROP project_id');
        $this->addSql('ALTER TABLE poll DROP FOREIGN KEY FK_84BCFA45ED13E51A');
        $this->addSql('DROP INDEX IDX_84BCFA45ED13E51A ON poll');
        $this->addSql('ALTER TABLE poll DROP community_topic_id');
    }
}
