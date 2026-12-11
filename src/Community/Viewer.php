<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityCategory;
use App\Entity\CommunityMember;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\Organization;
use App\Entity\PublicSettings;

/**
 * Who looks at the public forum of an organization: anonymous, a forum member or a moderator.
 * All visibility rules of the forum in one place; the repositories use the same rules in their queries.
 */
final readonly class Viewer
{
    public function __construct(
        public PublicSettings $settings,
        public ?CommunityMember $member,
        public bool $moderator,
        /** Logged in with a Rokoso account, but without a forum profile yet */
        public bool $loggedIn = false,
        /** Administrator of the organization: categories, moderators, forum settings */
        public bool $admin = false,
    ) {
    }

    public function getOrganization(): Organization
    {
        return $this->settings->getOrganization();
    }

    public function getSlug(): string
    {
        return (string) $this->settings->getSlug();
    }

    public function canRead(CommunityCategory $category): bool
    {
        return $category->getOrganization() === $this->getOrganization() && ($category->isPublic() || null !== $this->member || $this->moderator);
    }

    public function canSee(CommunityTopic $topic): bool
    {
        return $this->canRead($topic->getCategory())
            && ($this->moderator || (!$topic->isDeleted() && (!$topic->isPending() || $this->isAuthor($topic->getAuthor()))));
    }

    public function canSeePost(CommunityPost $post): bool
    {
        return $this->canSee($post->getTopic())
            && ($this->moderator || (!$post->isDeleted() && (!$post->isPending() || $this->isAuthor($post->getAuthor()))));
    }

    /** May write (posts, likes, reports): forum profile, not suspended */
    public function canParticipate(): bool
    {
        return null !== $this->member && !$this->member->isSuspended();
    }

    public function canCreateTopic(CommunityCategory $category): bool
    {
        return $this->canParticipate() && $this->canRead($category) && (!$category->isModeratorsOnly() || $this->moderator);
    }

    public function canReply(CommunityTopic $topic): bool
    {
        return $this->canParticipate() && $this->canSee($topic) && !$topic->isDeleted() && (!$topic->isClosed() || $this->moderator);
    }

    public function canEdit(CommunityPost $post): bool
    {
        return $this->canParticipate() && !$post->isDeleted() && ($this->moderator || ($this->isAuthor($post->getAuthor()) && !$post->getTopic()->isClosed()));
    }

    public function canMarkSolution(CommunityTopic $topic): bool
    {
        return $topic->getCategory()->hasSolutions() && $this->canParticipate() && ($this->moderator || $this->isAuthor($topic->getAuthor()));
    }

    public function isAuthor(?CommunityMember $author): bool
    {
        return null !== $author && null !== $this->member && $author->getId() === $this->member->getId();
    }
}
