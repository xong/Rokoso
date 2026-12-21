<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Forum: internal category "Intern" for organizations whose internal forum was taken over without areas';
    }

    public function up(Schema $schema): void
    {
        // same as InternalForumMerger::internalCategory() does for new merges; skipped if the slug is taken
        $this->addSql(<<<'SQL'
            INSERT INTO community_category (organization_id, name, slug, description, color, position, access, moderators_only, solutions, topic_count)
            SELECT o.id, 'Intern', 'intern', 'Nur Mitglieder der Organisation lesen und schreiben hier – wie bisher im internen Forum.', '#417230',
                   COALESCE((SELECT MAX(c.position) FROM community_category c WHERE c.organization_id = o.id), 0) + 1, 'organization', 0, 0, 0
            FROM organization o
            WHERE o.forum_merged_at IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM community_category c WHERE c.organization_id = o.id AND c.access = 'organization')
              AND NOT EXISTS (SELECT 1 FROM community_category c WHERE c.organization_id = o.id AND c.slug = 'intern')
            SQL);
    }

    public function down(Schema $schema): void
    {
        // the category may hold topics by now: keep it
    }
}
