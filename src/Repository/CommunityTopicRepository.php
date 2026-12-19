<?php

declare(strict_types=1);

namespace App\Repository;

use App\Community\Viewer;
use App\Entity\CommunityCategory;
use App\Entity\CommunityMember;
use App\Entity\CommunityTopic;
use App\Entity\CommunityTopicUser;
use App\Enum\CommunityAccess;
use App\Enum\CommunityWatch;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Topic lists of the public forum (Neueste, Neu, Ungelesen, Top, per category) – always through visibleQuery().
 *
 * @extends ServiceEntityRepository<CommunityTopic>
 */
class CommunityTopicRepository extends ServiceEntityRepository
{
    public const int PER_PAGE = 30;
    /** Topics count as "new" for this long (and only after joining) */
    public const string NEW_PERIOD = '-2 days';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CommunityTopic::class);
    }

    /**
     * Topics the viewer may see: readable category, not deleted, approved (own pending topics too).
     */
    public function visibleQuery(Viewer $viewer, ?CommunityCategory $category = null): QueryBuilder
    {
        $qb = $this->createQueryBuilder('t')
            ->addSelect('c', 'a', 'lp')
            ->join('t.category', 'c')
            ->leftJoin('t.author', 'a')
            ->leftJoin('t.lastPoster', 'lp')
            ->andWhere('c.organization = :organization')
            ->andWhere('t.deletedAt IS NULL')
            ->setParameter('organization', $viewer->getOrganization());
        if (null === $viewer->member && !$viewer->forumModerator) {
            $qb->andWhere('c.access = :public')->setParameter('public', CommunityAccess::Public);
        }
        // closed groups only for their members, also not for the forum moderation
        $groups = $viewer->groupCategoryIds();
        if ([] === $groups) {
            $qb->andWhere('c.access <> :group');
        } else {
            $qb->andWhere('c.access <> :group OR c.id IN (:groups)')->setParameter('groups', $groups);
        }
        $qb->setParameter('group', CommunityAccess::Group);
        // internal categories only for members of the organization
        if (!$viewer->orgMember) {
            $qb->andWhere('c.access <> :internal')->setParameter('internal', CommunityAccess::Organization);
        }
        if (!$viewer->moderator) {
            if (null !== $viewer->member) {
                $qb->andWhere('t.pending = false OR t.author = :me')->setParameter('me', $viewer->member);
            } else {
                $qb->andWhere('t.pending = false');
            }
        }
        if (null !== $category) {
            $qb->andWhere('t.category = :category')->setParameter('category', $category);
        }

        return $qb;
    }

    /**
     * @return Paginator<CommunityTopic>
     */
    public function latest(Viewer $viewer, ?CommunityCategory $category, int $page): Paginator
    {
        $qb = $this->visibleQuery($viewer, $category)
            ->orderBy('t.pinned', \SortDirection::Descending)
            ->addOrderBy('t.lastPostAt', \SortDirection::Descending);

        return $this->page($qb, $page);
    }

    /**
     * Created recently (after joining), not opened yet, not by myself.
     *
     * @return Paginator<CommunityTopic>
     */
    public function new(Viewer $viewer, ?CommunityCategory $category, int $page): Paginator
    {
        return $this->page($this->newQuery($viewer, $category)->orderBy('t.createdAt', \SortDirection::Descending), $page);
    }

    /**
     * Followed topics (tracking/watching) with posts after the last read one.
     *
     * @return Paginator<CommunityTopic>
     */
    public function unread(Viewer $viewer, ?CommunityCategory $category, int $page): Paginator
    {
        return $this->page($this->unreadQuery($viewer, $category)->orderBy('t.lastPostAt', \SortDirection::Descending), $page);
    }

    /**
     * Most liked and answered topics of a period.
     *
     * @return Paginator<CommunityTopic>
     */
    public function top(Viewer $viewer, ?CommunityCategory $category, ?\DateTimeImmutable $since, int $page): Paginator
    {
        $qb = $this->visibleQuery($viewer, $category)
            ->andWhere('t.pending = false')
            ->orderBy('t.likeCount', \SortDirection::Descending)
            ->addOrderBy('t.postCount', \SortDirection::Descending)
            ->addOrderBy('t.views', \SortDirection::Descending);
        if (null !== $since) {
            $qb->andWhere('t.createdAt >= :since')->setParameter('since', $since);
        }

        return $this->page($qb, $page);
    }

    /**
     * Topics opened by a member (profile).
     *
     * @return list<CommunityTopic>
     */
    public function byAuthor(Viewer $viewer, CommunityMember $author, int $limit = 30): array
    {
        /* @var list<CommunityTopic> */
        return $this->visibleQuery($viewer)
            ->andWhere('t.author = :author')
            ->setParameter('author', $author)
            ->orderBy('t.createdAt', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    public function countNew(Viewer $viewer): int
    {
        return null === $viewer->member ? 0 : (int) $this->newQuery($viewer, null)->select('COUNT(t.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
    }

    public function countUnread(Viewer $viewer): int
    {
        return null === $viewer->member ? 0 : (int) $this->unreadQuery($viewer, null)->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * Read state per topic id for the lists.
     *
     * @param iterable<CommunityTopic> $topics
     *
     * @return array<int, CommunityTopicUser>
     */
    public function topicUsers(?CommunityMember $member, iterable $topics): array
    {
        $ids = [];
        foreach ($topics as $topic) {
            $ids[] = $topic->getId();
        }
        if (null === $member || [] === $ids) {
            return [];
        }
        $states = [];
        /** @var list<CommunityTopicUser> $rows */
        $rows = $this->getEntityManager()->createQuery('SELECT tu FROM App\Entity\CommunityTopicUser tu WHERE tu.member = :member AND tu.topic IN (:ids)')
            ->setParameter('member', $member)->setParameter('ids', $ids)->getResult();
        foreach ($rows as $row) {
            $states[(int) $row->getTopic()->getId()] = $row;
        }

        return $states;
    }

    public function topicUser(CommunityTopic $topic, CommunityMember $member): ?CommunityTopicUser
    {
        return $this->getEntityManager()->getRepository(CommunityTopicUser::class)->findOneBy(['topic' => $topic, 'member' => $member]);
    }

    /**
     * Followers of a topic on the level "watching" (notification for every post).
     *
     * @return list<CommunityMember>
     */
    public function watchers(CommunityTopic $topic): array
    {
        /* @var list<CommunityMember> */
        return $this->getEntityManager()->createQuery(
            'SELECT m FROM App\Entity\CommunityMember m JOIN App\Entity\CommunityTopicUser tu ON tu.member = m WHERE tu.topic = :topic AND tu.level = :level',
        )->setParameter('topic', $topic)->setParameter('level', CommunityWatch::Watching)->getResult();
    }

    private function newQuery(Viewer $viewer, ?CommunityCategory $category): QueryBuilder
    {
        $member = $viewer->member;
        $since = new \DateTimeImmutable(self::NEW_PERIOD);
        if (null !== $member && $member->getCreatedAt() > $since) {
            $since = $member->getCreatedAt()->modify('-1 hour');
        }

        return $this->visibleQuery($viewer, $category)
            ->leftJoin(CommunityTopicUser::class, 'tu', 'ON', 'tu.topic = t AND tu.member = :member')
            ->andWhere('tu.id IS NULL')
            ->andWhere('t.pending = false')
            ->andWhere('t.createdAt >= :since')
            ->andWhere('t.author IS NULL OR t.author <> :member')
            ->setParameter('member', $member)
            ->setParameter('since', $since);
    }

    private function unreadQuery(Viewer $viewer, ?CommunityCategory $category): QueryBuilder
    {
        return $this->visibleQuery($viewer, $category)
            ->join(CommunityTopicUser::class, 'tu', 'ON', 'tu.topic = t AND tu.member = :member')
            ->andWhere('tu.level IN (:levels)')
            ->andWhere('tu.lastRead < t.highestNumber')
            ->setParameter('member', $viewer->member)
            ->setParameter('levels', [CommunityWatch::Tracking, CommunityWatch::Watching]);
    }

    /**
     * @return Paginator<CommunityTopic>
     */
    private function page(QueryBuilder $qb, int $page): Paginator
    {
        $qb->setFirstResult((max(1, $page) - 1) * self::PER_PAGE)->setMaxResults(self::PER_PAGE);

        return new Paginator($qb, fetchJoinCollection: false);
    }
}
