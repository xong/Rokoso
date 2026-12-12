<?php

declare(strict_types=1);

namespace App\Repository;

use App\Community\Viewer;
use App\Entity\CommunityBookmark;
use App\Entity\CommunityFlag;
use App\Entity\CommunityLike;
use App\Entity\CommunityMember;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\Organization;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CommunityPost>
 */
class CommunityPostRepository extends ServiceEntityRepository
{
    public const int PER_PAGE = 20;

    public function __construct(ManagerRegistry $registry, private readonly CommunityTopicRepository $topics)
    {
        parent::__construct($registry, CommunityPost::class);
    }

    /**
     * Posts of a topic the viewer may see: approved (and own pending ones); the moderation also sees deleted ones.
     */
    public function inTopicQuery(Viewer $viewer, CommunityTopic $topic): QueryBuilder
    {
        $qb = $this->createQueryBuilder('p')
            ->addSelect('a', 'u')
            ->leftJoin('p.author', 'a')
            ->leftJoin('a.user', 'u')
            ->andWhere('p.topic = :topic')
            ->setParameter('topic', $topic);
        if (!$viewer->moderator) {
            $qb->andWhere('p.deletedAt IS NULL');
            if (null !== $viewer->member) {
                $qb->andWhere('p.pending = false OR p.author = :me')->setParameter('me', $viewer->member);
            } else {
                $qb->andWhere('p.pending = false');
            }
        }

        return $qb;
    }

    /**
     * @return list<CommunityPost>
     */
    public function page(Viewer $viewer, CommunityTopic $topic, int $page): array
    {
        /* @var list<CommunityPost> */
        return $this->inTopicQuery($viewer, $topic)
            ->orderBy('p.number', \SortDirection::Ascending)
            ->setFirstResult((max(1, $page) - 1) * self::PER_PAGE)
            ->setMaxResults(self::PER_PAGE)
            ->getQuery()->getResult();
    }

    /**
     * Next posts after resp. before a number (endless stream of the topic view).
     *
     * @return list<CommunityPost>
     */
    public function around(Viewer $viewer, CommunityTopic $topic, int $number, bool $after, int $limit = self::PER_PAGE): array
    {
        /** @var list<CommunityPost> $posts */
        $posts = $this->inTopicQuery($viewer, $topic)
            ->andWhere($after ? 'p.number > :number' : 'p.number < :number')->setParameter('number', $number)
            ->orderBy('p.number', $after ? \SortDirection::Ascending : \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()->getResult();

        return $after ? $posts : array_reverse($posts);
    }

    /**
     * Numbers and dates of all posts the viewer sees, in order (timeline and stream of the topic view).
     *
     * @return list<array{0: int, 1: int}>
     */
    public function stream(Viewer $viewer, CommunityTopic $topic): array
    {
        /** @var list<array{number: int, createdAt: \DateTimeImmutable}> $rows */
        $rows = $this->inTopicQuery($viewer, $topic)
            ->select('p.number', 'p.createdAt')
            ->resetDQLPart('join')
            ->orderBy('p.number', \SortDirection::Ascending)
            ->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => [(int) $row['number'], $row['createdAt']->getTimestamp()], $rows);
    }

    public function countInTopic(Viewer $viewer, CommunityTopic $topic): int
    {
        return (int) $this->inTopicQuery($viewer, $topic)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
    }

    /** Page on which the post with the number appears for the viewer. */
    public function pageOf(Viewer $viewer, CommunityTopic $topic, int $number): int
    {
        $before = (int) $this->inTopicQuery($viewer, $topic)->select('COUNT(p.id)')
            ->andWhere('p.number < :number')->setParameter('number', $number)
            ->getQuery()->getSingleScalarResult();

        return intdiv($before, self::PER_PAGE) + 1;
    }

    public function findByNumber(CommunityTopic $topic, int $number): ?CommunityPost
    {
        return $this->findOneBy(['topic' => $topic, 'number' => $number]);
    }

    /** Highest number of an approved, not deleted post (for "unread"). */
    public function highestVisible(CommunityTopic $topic): ?CommunityPost
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.topic = :topic')
            ->andWhere('p.pending = false')
            ->andWhere('p.deletedAt IS NULL')
            ->setParameter('topic', $topic)
            ->orderBy('p.number', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    public function countVisible(CommunityTopic $topic): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.topic = :topic')
            ->andWhere('p.pending = false')
            ->andWhere('p.deletedAt IS NULL')
            ->setParameter('topic', $topic)
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * Full-text search (title and text) in the topics the viewer may see.
     *
     * @return list<CommunityPost>
     */
    public function search(Viewer $viewer, string $query, int $limit = 50): array
    {
        $words = array_slice(array_filter(preg_split('/\s+/', trim($query)) ?: [], static fn (string $w): bool => mb_strlen($w) >= 2), 0, 5);
        if ([] === $words) {
            return [];
        }
        // starts from the visible topics, so the rules stay in one place
        $qb = $this->topics->visibleQuery($viewer)
            ->select('p')
            ->join(CommunityPost::class, 'p', 'ON', 'p.topic = t')
            ->andWhere('p.pending = false')
            ->andWhere('p.deletedAt IS NULL')
            ->andWhere('p.hiddenAt IS NULL')
            ->andWhere('t.pending = false')
            ->orderBy('p.createdAt', \SortDirection::Descending)
            ->setMaxResults($limit);
        foreach ($words as $i => $word) {
            $qb->andWhere(\sprintf('p.body LIKE :w%1$d OR (p.number = 1 AND t.title LIKE :w%1$d)', $i))
                ->setParameter('w'.$i, '%'.addcslashes($word, '%_').'%');
        }

        /* @var list<CommunityPost> */
        return $qb->getQuery()->getResult();
    }

    /**
     * Recent posts of a member (profile "Aktivität").
     *
     * @return list<CommunityPost>
     */
    public function byAuthor(Viewer $viewer, CommunityMember $author, int $limit = 30): array
    {
        $posts = $this->createQueryBuilder('p')
            ->addSelect('t')
            ->join('p.topic', 't')
            ->andWhere('p.author = :author')
            ->andWhere('p.deletedAt IS NULL')
            ->andWhere('t.deletedAt IS NULL')
            ->setParameter('author', $author)
            ->orderBy('p.createdAt', \SortDirection::Descending)
            ->setMaxResults($limit * 2)
            ->getQuery()->getResult();

        /* @var list<CommunityPost> */
        return \array_slice(array_values(array_filter($posts, $viewer->canSeePost(...))), 0, $limit);
    }

    /**
     * Posts waiting for approval (review queue).
     *
     * @return list<CommunityPost>
     */
    public function pending(Organization $organization): array
    {
        /* @var list<CommunityPost> */
        return $this->moderationQuery($organization)
            ->andWhere('p.pending = true')
            ->orderBy('p.createdAt', \SortDirection::Ascending)
            ->getQuery()->getResult();
    }

    /**
     * Posts with open reports, with the reports.
     *
     * @return list<array{post: CommunityPost, flags: list<CommunityFlag>}>
     */
    public function flagged(Organization $organization): array
    {
        /** @var list<CommunityFlag> $flags */
        $flags = $this->getEntityManager()->createQuery(
            'SELECT f, p, t, m FROM App\Entity\CommunityFlag f JOIN f.post p JOIN p.topic t JOIN t.category c JOIN f.member m
             WHERE c.organization = :organization AND f.resolvedAt IS NULL ORDER BY f.createdAt ASC',
        )->setParameter('organization', $organization)->getResult();
        $grouped = [];
        foreach ($flags as $flag) {
            $id = (int) $flag->getPost()->getId();
            $grouped[$id] ??= ['post' => $flag->getPost(), 'flags' => []];
            $grouped[$id]['flags'][] = $flag;
        }

        return array_values($grouped);
    }

    public function countReview(Organization $organization): int
    {
        $pending = (int) $this->moderationQuery($organization)->select('COUNT(p.id)')->andWhere('p.pending = true')->getQuery()->getSingleScalarResult();
        $flagged = (int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(DISTINCT p.id) FROM App\Entity\CommunityFlag f JOIN f.post p JOIN p.topic t JOIN t.category c WHERE c.organization = :organization AND f.resolvedAt IS NULL',
        )->setParameter('organization', $organization)->getSingleScalarResult();

        return $pending + $flagged;
    }

    /**
     * @return list<CommunityFlag>
     */
    public function openFlags(CommunityPost $post): array
    {
        /* @var list<CommunityFlag> */
        return $this->getEntityManager()->getRepository(CommunityFlag::class)->findBy(['post' => $post, 'resolvedAt' => null]);
    }

    public function findFlag(CommunityPost $post, CommunityMember $member): ?CommunityFlag
    {
        return $this->getEntityManager()->getRepository(CommunityFlag::class)->findOneBy(['post' => $post, 'member' => $member]);
    }

    public function findLike(CommunityPost $post, CommunityMember $member): ?CommunityLike
    {
        return $this->getEntityManager()->getRepository(CommunityLike::class)->findOneBy(['post' => $post, 'member' => $member]);
    }

    public function findBookmark(CommunityPost $post, CommunityMember $member): ?CommunityBookmark
    {
        return $this->getEntityManager()->getRepository(CommunityBookmark::class)->findOneBy(['post' => $post, 'member' => $member]);
    }

    /**
     * Ids of the given posts the member liked resp. bookmarked.
     *
     * @param list<CommunityPost> $posts
     *
     * @return array{liked: list<int>, bookmarked: list<int>}
     */
    public function marks(?CommunityMember $member, array $posts): array
    {
        if (null === $member || [] === $posts) {
            return ['liked' => [], 'bookmarked' => []];
        }
        $em = $this->getEntityManager();
        $ids = array_map(static fn (CommunityPost $p): ?int => $p->getId(), $posts);

        return [
            'liked' => array_values(array_map(intval(...), $em->createQuery('SELECT IDENTITY(l.post) FROM App\Entity\CommunityLike l WHERE l.member = :m AND l.post IN (:ids)')
                ->setParameter('m', $member)->setParameter('ids', $ids)->getSingleColumnResult())),
            'bookmarked' => array_values(array_map(intval(...), $em->createQuery('SELECT IDENTITY(b.post) FROM App\Entity\CommunityBookmark b WHERE b.member = :m AND b.post IN (:ids)')
                ->setParameter('m', $member)->setParameter('ids', $ids)->getSingleColumnResult())),
        ];
    }

    /**
     * Bookmarked posts of a member that are still visible.
     *
     * @return list<CommunityBookmark>
     */
    public function bookmarks(Viewer $viewer, CommunityMember $member): array
    {
        /** @var list<CommunityBookmark> $bookmarks */
        $bookmarks = $this->getEntityManager()->createQuery(
            'SELECT b, p, t FROM App\Entity\CommunityBookmark b JOIN b.post p JOIN p.topic t WHERE b.member = :member ORDER BY b.createdAt DESC',
        )->setParameter('member', $member)->getResult();

        return array_values(array_filter($bookmarks, static fn (CommunityBookmark $b): bool => $viewer->canSeePost($b->getPost())));
    }

    /**
     * Who liked a post (names under the post).
     *
     * @return list<string>
     */
    public function likers(CommunityPost $post, int $limit = 20): array
    {
        return array_values(array_map(strval(...), $this->getEntityManager()->createQuery(
            'SELECT m.username FROM App\Entity\CommunityLike l JOIN l.member m WHERE l.post = :post ORDER BY l.createdAt ASC',
        )->setParameter('post', $post)->setMaxResults($limit)->getSingleColumnResult()));
    }

    private function moderationQuery(Organization $organization): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->addSelect('t', 'a')
            ->join('p.topic', 't')
            ->join('t.category', 'c')
            ->leftJoin('p.author', 'a')
            ->andWhere('c.organization = :organization')
            ->andWhere('p.deletedAt IS NULL')
            ->setParameter('organization', $organization);
    }
}
