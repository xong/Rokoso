<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityCategory;
use App\Entity\CommunityGroupMember;
use App\Entity\CommunityMember;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\Organization;
use App\Entity\PublicSettings;
use App\Enum\CommunityAccess;

/**
 * Who looks at the public forum of an organization: anonymous, a forum member or a moderator.
 * All visibility rules of the forum in one place; the repositories use the same rules in their queries.
 *
 * Closed groups ({@see CommunityAccess::Group}) are read only by their active members, also not by the
 * forum moderation; inside a group its leadership moderates ({@see self::in()}).
 */
final readonly class Viewer
{
    /** Moderator of the whole forum (header, review queue), independent of the category looked at */
    public bool $forumModerator;

    /**
     * @param array<int, CommunityGroupMember> $groups memberships in closed groups by category id (also pending ones)
     */
    public function __construct(
        public PublicSettings $settings,
        public ?CommunityMember $member,
        /** Moderates what is looked at: the forum, or inside a group its leadership */
        public bool $moderator,
        /** Logged in with a Rokoso account, but without a forum profile yet */
        public bool $loggedIn = false,
        /** Administrator of the organization: categories, moderators, forum settings */
        public bool $admin = false,
        public array $groups = [],
        ?bool $forumModerator = null,
        /** Full member of the organization: reads its internal categories ({@see CommunityAccess::Organization}) */
        public bool $orgMember = false,
    ) {
        $this->forumModerator = $forumModerator ?? $moderator;
    }

    /**
     * The same person, with the moderation rights for one category: in a closed group only its leadership
     * moderates, elsewhere the forum moderation.
     */
    public function in(CommunityCategory $category): self
    {
        $moderator = CommunityAccess::Group === $category->getAccess() ? $this->isGroupOwner($category) : $this->forumModerator;

        return new self($this->settings, $this->member, $moderator, $this->loggedIn, $this->admin, $this->groups, $this->forumModerator, $this->orgMember);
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
        if ($category->getOrganization() !== $this->getOrganization()) {
            return false;
        }
        if (CommunityAccess::Group === $category->getAccess()) {
            return $this->isGroupMember($category);
        }
        // internal categories: members of the organization only, also not for forum moderators from outside
        if (CommunityAccess::Organization === $category->getAccess()) {
            return $this->orgMember;
        }

        return $category->isPublic() || null !== $this->member || $this->forumModerator;
    }

    /** Active member of the closed group of the category. */
    public function isGroupMember(CommunityCategory $category): bool
    {
        $membership = $this->groups[(int) $category->getId()] ?? null;

        return null !== $membership && $membership->isActive() && null !== $this->member && !$this->member->isDeleted();
    }

    public function isGroupOwner(CommunityCategory $category): bool
    {
        return $this->isGroupMember($category) && ($this->groups[(int) $category->getId()] ?? null)?->isOwner();
    }

    public function groupMembership(CommunityCategory $category): ?CommunityGroupMember
    {
        return $this->groups[(int) $category->getId()] ?? null;
    }

    /**
     * Categories of the closed groups the viewer belongs to (for the queries).
     *
     * @return list<int>
     */
    public function groupCategoryIds(): array
    {
        $ids = [];
        foreach ($this->groups as $id => $membership) {
            if ($membership->isActive()) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function canSee(CommunityTopic $topic): bool
    {
        $moderator = $this->moderates($topic->getCategory());

        return $this->canRead($topic->getCategory())
            && ($moderator || (!$topic->isDeleted() && (!$topic->isPending() || $this->isAuthor($topic->getAuthor()))));
    }

    public function canSeePost(CommunityPost $post): bool
    {
        $moderator = $this->moderates($post->getTopic()->getCategory());

        return $this->canSee($post->getTopic())
            && ($moderator || (!$post->isDeleted() && (!$post->isPending() || $this->isAuthor($post->getAuthor()))));
    }

    /** Moderation rights for the category (a viewer scoped with {@see self::in()} already carries them). */
    public function moderates(CommunityCategory $category): bool
    {
        return CommunityAccess::Group === $category->getAccess() ? $this->isGroupOwner($category) : $this->moderator;
    }

    /** May write (posts, likes, reports): forum profile, not suspended */
    public function canParticipate(): bool
    {
        return null !== $this->member && !$this->member->isSuspended();
    }

    public function canCreateTopic(CommunityCategory $category): bool
    {
        return $this->canParticipate() && $this->canRead($category) && !$this->isArchived($category)
            && (!$category->isModeratorsOnly() || $this->moderates($category));
    }

    public function canReply(CommunityTopic $topic): bool
    {
        return $this->canParticipate() && $this->canSee($topic) && !$topic->isDeleted() && !$this->isArchived($topic->getCategory())
            && (!$topic->isClosed() || $this->moderates($topic->getCategory()));
    }

    public function canEdit(CommunityPost $post): bool
    {
        $category = $post->getTopic()->getCategory();

        return $this->canParticipate() && !$post->isDeleted() && !$this->isArchived($category)
            && ($this->moderates($category) || ($this->isAuthor($post->getAuthor()) && !$post->getTopic()->isClosed()));
    }

    public function canMarkSolution(CommunityTopic $topic): bool
    {
        return $topic->getCategory()->hasSolutions() && $this->canParticipate() && ($this->moderates($topic->getCategory()) || $this->isAuthor($topic->getAuthor()));
    }

    public function isAuthor(?CommunityMember $author): bool
    {
        return null !== $author && null !== $this->member && $author->getId() === $this->member->getId();
    }

    /** Archived group: read-only */
    private function isArchived(CommunityCategory $category): bool
    {
        return CommunityAccess::Group === $category->getAccess() && (bool) $this->groupMembership($category)?->getGroup()->isArchived();
    }
}
