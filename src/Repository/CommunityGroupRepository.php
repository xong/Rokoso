<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CommunityCategory;
use App\Entity\CommunityGroup;
use App\Entity\CommunityGroupInvite;
use App\Entity\CommunityGroupMember;
use App\Entity\CommunityMember;
use App\Entity\Organization;
use App\Enum\CommunityGroupRole;
use App\Enum\CommunityGroupVisibility;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Closed groups of the public forum, their members and invitation links.
 *
 * @extends ServiceEntityRepository<CommunityGroup>
 */
class CommunityGroupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CommunityGroup::class);
    }

    public function findForCategory(CommunityCategory $category): ?CommunityGroup
    {
        return $this->findOneBy(['category' => $category]);
    }

    /**
     * Groups of the organization: those the member belongs to (or asked to join) and the listed ones.
     *
     * @return list<CommunityGroup>
     */
    public function findVisible(Organization $organization, ?CommunityMember $member): array
    {
        $qb = $this->createQueryBuilder('g')
            ->addSelect('c')
            ->join('g.category', 'c')
            ->andWhere('c.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('c.name', \SortDirection::Ascending);
        if (null === $member) {
            $qb->andWhere('g.visibility = :listed');
        } else {
            $qb->leftJoin(CommunityGroupMember::class, 'gm', 'ON', 'gm.group = g AND gm.member = :member')
                ->andWhere('g.visibility = :listed OR gm.id IS NOT NULL')
                ->setParameter('member', $member);
        }
        $qb->setParameter('listed', CommunityGroupVisibility::Listed);

        /* @var list<CommunityGroup> */
        return $qb->getQuery()->getResult();
    }

    /**
     * All groups of the organization (administrators: name, size and leadership, no content).
     *
     * @return list<CommunityGroup>
     */
    public function findForOrganization(Organization $organization): array
    {
        /* @var list<CommunityGroup> */
        return $this->createQueryBuilder('g')
            ->addSelect('c')
            ->join('g.category', 'c')
            ->andWhere('c.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('c.name', \SortDirection::Ascending)
            ->getQuery()->getResult();
    }

    public function membership(CommunityGroup $group, CommunityMember $member): ?CommunityGroupMember
    {
        return $this->getEntityManager()->getRepository(CommunityGroupMember::class)->findOneBy(['group' => $group, 'member' => $member]);
    }

    /** Both are active members of the same closed group (they know each other, e.g. parents of one class). */
    public function shareGroup(CommunityMember $a, CommunityMember $b): bool
    {
        return (int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(a.id) FROM App\Entity\CommunityGroupMember a JOIN App\Entity\CommunityGroupMember b ON b.group = a.group
             WHERE a.member = :a AND b.member = :b AND a.pending = false AND b.pending = false',
        )->setParameter('a', $a)->setParameter('b', $b)->getSingleScalarResult() > 0;
    }

    /**
     * Memberships of a forum profile by category id (active and pending).
     *
     * @return array<int, CommunityGroupMember>
     */
    public function membershipsByCategory(CommunityMember $member): array
    {
        /** @var list<CommunityGroupMember> $rows */
        $rows = $this->getEntityManager()->createQuery(
            'SELECT gm, g, c FROM App\Entity\CommunityGroupMember gm JOIN gm.group g JOIN g.category c WHERE gm.member = :member',
        )->setParameter('member', $member)->getResult();
        $list = [];
        foreach ($rows as $row) {
            $list[(int) $row->getGroup()->getCategory()->getId()] = $row;
        }

        return $list;
    }

    /**
     * Active members, leadership first, then by name.
     *
     * @return list<CommunityGroupMember>
     */
    public function members(CommunityGroup $group, bool $pending = false): array
    {
        /* @var list<CommunityGroupMember> */
        return $this->getEntityManager()->createQuery(
            'SELECT gm, m FROM App\Entity\CommunityGroupMember gm JOIN gm.member m
             WHERE gm.group = :group AND gm.pending = :pending AND m.deletedAt IS NULL
             ORDER BY gm.role DESC, m.username ASC',
        )->setParameter('group', $group)->setParameter('pending', $pending)->getResult();
    }

    /**
     * Active members that may be notified about a new post.
     *
     * @return list<CommunityGroupMember>
     */
    public function activeMembers(CommunityCategory $category): array
    {
        /* @var list<CommunityGroupMember> */
        return $this->getEntityManager()->createQuery(
            'SELECT gm, m FROM App\Entity\CommunityGroupMember gm JOIN gm.group g JOIN gm.member m
             WHERE g.category = :category AND gm.pending = false AND m.deletedAt IS NULL',
        )->setParameter('category', $category)->getResult();
    }

    public function countOwners(CommunityGroup $group): int
    {
        return (int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(gm.id) FROM App\Entity\CommunityGroupMember gm WHERE gm.group = :group AND gm.pending = false AND gm.role = :owner',
        )->setParameter('group', $group)->setParameter('owner', CommunityGroupRole::Owner)->getSingleScalarResult();
    }

    /** Recounts the active members (shown in lists). */
    public function refreshCount(CommunityGroup $group): void
    {
        $group->setMemberCount((int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(gm.id) FROM App\Entity\CommunityGroupMember gm JOIN gm.member m WHERE gm.group = :group AND gm.pending = false AND m.deletedAt IS NULL',
        )->setParameter('group', $group)->getSingleScalarResult());
    }

    /**
     * Requests waiting for the leadership of the member's groups.
     */
    public function countRequestsFor(CommunityMember $owner): int
    {
        return (int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(r.id) FROM App\Entity\CommunityGroupMember r
             JOIN App\Entity\CommunityGroupMember o ON o.group = r.group
             WHERE o.member = :owner AND o.role = :role AND o.pending = false AND r.pending = true',
        )->setParameter('owner', $owner)->setParameter('role', CommunityGroupRole::Owner)->getSingleScalarResult();
    }

    public function findInvite(string $token): ?CommunityGroupInvite
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }

        return $this->getEntityManager()->getRepository(CommunityGroupInvite::class)->findOneBy(['tokenHash' => CommunityGroupInvite::hash($token)]);
    }

    /**
     * Links that can still be used, newest first.
     *
     * @return list<CommunityGroupInvite>
     */
    public function validInvites(CommunityGroup $group): array
    {
        /** @var list<CommunityGroupInvite> $invites */
        $invites = $this->getEntityManager()->getRepository(CommunityGroupInvite::class)->findBy(['group' => $group, 'revokedAt' => null], ['createdAt' => 'DESC']);

        return array_values(array_filter($invites, static fn (CommunityGroupInvite $i): bool => $i->isValid()));
    }

    /**
     * Archived groups whose archive date lies before the cut-off (retention).
     *
     * @return list<CommunityGroup>
     */
    public function findArchivedBefore(\DateTimeImmutable $before): array
    {
        /* @var list<CommunityGroup> */
        return $this->createQueryBuilder('g')
            ->andWhere('g.archivedAt IS NOT NULL')
            ->andWhere('g.archivedAt < :before')
            ->setParameter('before', $before)
            ->getQuery()->getResult();
    }
}
