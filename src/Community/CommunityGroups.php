<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityCategory;
use App\Entity\CommunityGroup;
use App\Entity\CommunityGroupInvite;
use App\Entity\CommunityGroupMember;
use App\Entity\CommunityMember;
use App\Entity\Organization;
use App\Enum\CommunityAccess;
use App\Enum\CommunityGroupRole;
use App\Enum\CommunityGroupVisibility;
use App\Repository\CommunityCategoryRepository;
use App\Repository\CommunityGroupRepository;
use App\Repository\CommunityNotificationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Closed groups of the public forum: create, join (link or request), confirm, leave, leadership, archive, delete.
 * Leaving removes everything personal that names the group's topics (notifications, read state).
 */
final readonly class CommunityGroups
{
    public function __construct(
        private EntityManagerInterface $em,
        private CommunityGroupRepository $groups,
        private CommunityCategoryRepository $categories,
        private CommunityNotificationRepository $notifications,
        private CommunityNotifier $notifier,
    ) {
    }

    /** Groups may be created by the moderation and, if the forum allows it, by trusted members. */
    public function canCreate(Viewer $viewer): bool
    {
        return $viewer->canParticipate() && ($viewer->forumModerator
            || ($viewer->settings->isForumGroups() && (bool) $viewer->member?->isTrusted()));
    }

    /** May share invitation links: the leadership, and members if the group allows it. */
    public function canInvite(Viewer $viewer, CommunityGroup $group): bool
    {
        $membership = $viewer->groupMembership($group->getCategory());

        return null !== $membership && $membership->isActive() && !$group->isArchived() && ($membership->isOwner() || $group->isMembersInvite());
    }

    /**
     * New group with its own category; the person creating it leads it (not flushed before persist, flushed here).
     */
    public function create(Viewer $viewer, string $name, ?string $description, CommunityGroupVisibility $visibility, bool $membersInvite): CommunityGroup
    {
        $member = $viewer->member ?? throw new \LogicException('Creating a group needs a forum profile.');
        $organization = $viewer->getOrganization();
        $category = (new CommunityCategory($organization))
            ->setName($name)
            ->setDescription($description)
            ->setAccess(CommunityAccess::Group)
            ->setSlug($this->freeSlug($organization, 'gruppe-'.CommunityCategory::slugify($name)))
            ->setPosition($this->categories->nextPosition($organization));
        $group = (new CommunityGroup($category, $member))->setVisibility($visibility)->setMembersInvite($membersInvite);
        $this->em->persist($category);
        $this->em->persist($group);
        $this->em->persist((new CommunityGroupMember($group, $member))->setRole(CommunityGroupRole::Owner));
        $group->setMemberCount(1);
        $this->em->flush();

        return $group;
    }

    /**
     * Joins or asks to join. An active membership stays as it is.
     */
    public function join(CommunityGroup $group, CommunityMember $member, bool $pending, ?CommunityMember $invitedBy = null): CommunityGroupMember
    {
        $membership = $this->groups->membership($group, $member);
        if (null !== $membership && $membership->isActive()) {
            return $membership;
        }
        if (null === $membership) {
            $membership = new CommunityGroupMember($group, $member, $invitedBy);
            $this->em->persist($membership);
        }
        $membership->setPending($pending);
        $this->em->flush();
        $this->groups->refreshCount($group);
        if ($pending) {
            $this->notifier->requested($group, $member);
        }
        $this->em->flush();

        return $membership;
    }

    /**
     * Joins with an invitation link; false if the link cannot be used (any more).
     */
    public function joinWithInvite(CommunityGroupInvite $invite, CommunityMember $member): ?CommunityGroupMember
    {
        $group = $invite->getGroup();
        if (!$invite->isValid() || $group->getOrganization() !== $member->getOrganization()) {
            return null;
        }
        $existing = $this->groups->membership($group, $member);
        if (null !== $existing && $existing->isActive()) {
            return $existing;
        }
        $invite->use();

        return $this->join($group, $member, $invite->needsApproval(), $invite->getCreatedBy());
    }

    public function confirm(CommunityGroupMember $membership): void
    {
        $membership->setPending(false);
        $this->em->flush();
        $this->groups->refreshCount($membership->getGroup());
        $this->em->flush();
    }

    /**
     * Leaves the group or is removed (also declines a request). Posts stay in the group.
     *
     * @return bool false if the last leader would leave a group that still has members
     */
    public function remove(CommunityGroupMember $membership): bool
    {
        $group = $membership->getGroup();
        if ($membership->isOwner() && 1 === $this->groups->countOwners($group) && $group->getMemberCount() > 1) {
            return false;
        }
        $member = $membership->getMember();
        $category = $group->getCategory();
        $this->notifications->deleteForCategory($member, $category);
        $this->em->createQuery('DELETE FROM App\Entity\CommunityTopicUser tu WHERE tu.member = :member AND tu.topic IN (SELECT t.id FROM App\Entity\CommunityTopic t WHERE t.category = :category)')
            ->setParameter('member', $member)->setParameter('category', $category)->execute();
        $this->em->remove($membership);
        $this->em->flush();
        $this->groups->refreshCount($group);
        $this->em->flush();

        return true;
    }

    /**
     * @return bool false if the group would be left without leadership
     */
    public function setOwner(CommunityGroupMember $membership, bool $owner): bool
    {
        if (!$owner && $membership->isOwner() && 1 === $this->groups->countOwners($membership->getGroup())) {
            return false;
        }
        $membership->setRole($owner ? CommunityGroupRole::Owner : CommunityGroupRole::Member);
        $this->em->flush();

        return true;
    }

    /**
     * New invitation link; returns the token (only its hash is kept, so the link is shown once).
     */
    public function invite(CommunityGroup $group, CommunityMember $by, int $days, ?int $maxUses, bool $approval): string
    {
        $token = CommunityGroupInvite::newToken();
        $invite = (new CommunityGroupInvite($group, $token, $days, $by))->setMaxUses($maxUses)->setApproval($approval);
        $this->em->persist($invite);
        $this->em->flush();

        return $token;
    }

    /** Archived groups are read-only; open links stop working. */
    public function archive(CommunityGroup $group, bool $archived): void
    {
        $group->setArchived($archived);
        $this->em->flush();
    }

    /**
     * Deletes the group with all topics, posts and memberships for good (database cascades from the category).
     */
    public function delete(CommunityGroup $group): void
    {
        $id = $group->getCategory()->getId();
        $this->em->createQuery('DELETE FROM App\Entity\CommunityCategory c WHERE c.id = :id')->setParameter('id', $id)->execute();
        // loaded topics, posts and memberships are gone in the database
        $this->em->clear();
    }

    private function freeSlug(Organization $organization, string $base): string
    {
        $base = mb_substr($base, 0, 54);
        $slug = $base;
        for ($i = 2; null !== $this->em->getRepository(CommunityCategory::class)->findOneBy(['organization' => $organization, 'slug' => $slug]); ++$i) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
