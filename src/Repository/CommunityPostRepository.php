<?php

declare(strict_types=1);

namespace App\Repository;

use App\Community\Viewer;
use App\Entity\CommunityBookmark;
use App\Entity\CommunityCategory;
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
        if (!$viewer->moderates($topic->getCategory())) {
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

    /**
     * Number of answers ("Antwort an") per post the viewer sees. Like Discourse, a single answer that is
     * the very next post is left out – it already stands right below.
     *
     * @param list<int> $numbers
     *
     * @return array<int, int> number => answers
     */
    public function replyCounts(Viewer $viewer, CommunityTopic $topic, array $numbers): array
    {
        if ([] === $numbers) {
            return [];
        }
        /** @var list<array{number: int, replyTo: int}> $rows */
        $rows = $this->inTopicQuery($viewer, $topic)
            ->select('p.number', 'p.replyTo')
            ->resetDQLPart('join')
            ->andWhere('p.replyTo IN (:numbers)')->setParameter('numbers', $numbers)
            ->getQuery()->getArrayResult();
        $replies = [];
        foreach ($rows as $row) {
            $replies[(int) $row['replyTo']][] = (int) $row['number'];
        }
        $counts = [];
        foreach ($replies as $number => $list) {
            if (1 < \count($list) || $list[0] !== $number + 1) {
                $counts[$number] = \count($list);
            }
        }

        return $counts;
    }

    /**
     * Answers to a post (expanded below it).
     *
     * @return list<CommunityPost>
     */
    public function replies(Viewer $viewer, CommunityTopic $topic, int $number, int $limit = 50): array
    {
        /* @var list<CommunityPost> */
        return $this->inTopicQuery($viewer, $topic)
            ->andWhere('p.replyTo = :number')->setParameter('number', $number)
            ->orderBy('p.number', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()->getResult();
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
     * Words of a search (at least two characters, at most five words) – also used to mark the hits.
     *
     * @return list<string>
     */
    public static function searchWords(string $query): array
    {
        return \array_slice(array_values(array_filter(preg_split('/\s+/u', trim($query)) ?: [], static fn (string $w): bool => mb_strlen($w) >= 2)), 0, 5);
    }

    /**
     * Full-text search (title and text) in the topics the viewer may see, optionally in one category,
     * since a date or only in the first posts (topics).
     *
     * @return list<CommunityPost>
     */
    public function search(Viewer $viewer, string $query, int $limit = 50, ?CommunityCategory $category = null, ?\DateTimeImmutable $since = null, bool $topicsOnly = false): array
    {
        $words = self::searchWords($query);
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
        if (null !== $category) {
            $qb->andWhere('t.category = :category')->setParameter('category', $category);
        }
        if (null !== $since) {
            $qb->andWhere('p.createdAt >= :since')->setParameter('since', $since);
        }
        if ($topicsOnly) {
            $qb->andWhere('p.number = 1');
        }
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
     * Who liked a post (avatars below the post), first likes first; left profiles are skipped.
     *
     * @return list<CommunityMember>
     */
    public function likers(CommunityPost $post, int $limit = 50): array
    {
        /** @var list<CommunityLike> $likes */
        $likes = $this->getEntityManager()->createQuery(
            'SELECT l, m, u FROM App\Entity\CommunityLike l JOIN l.member m LEFT JOIN m.user u WHERE l.post = :post ORDER BY l.createdAt ASC',
        )->setParameter('post', $post)->setMaxResults($limit)->getResult();

        return array_values(array_filter(array_map(static fn (CommunityLike $l): CommunityMember => $l->getMember(), $likes), static fn (CommunityMember $m): bool => !$m->isDeleted()));
    }

    /**
     * Who takes part in the listed topics (like the avatars of the Discourse topic list): the author first,
     * then the others by their latest post. One query for the whole page; hidden, pending and deleted posts do not count.
     *
     * @param iterable<CommunityTopic> $topics
     *
     * @return array<int, list<CommunityMember>> topic id => up to $limit members
     */
    public function posters(iterable $topics, int $limit = 5): array
    {
        $authors = [];
        foreach ($topics as $topic) {
            $authors[(int) $topic->getId()] = $topic->getAuthor();
        }
        if ([] === $authors) {
            return [];
        }
        /** @var list<array{topic: int, member: int, last: int}> $rows */
        $rows = $this->getEntityManager()->createQuery(
            'SELECT IDENTITY(p.topic) AS topic, IDENTITY(p.author) AS member, MAX(p.number) AS last FROM App\Entity\CommunityPost p
             WHERE p.topic IN (:topics) AND p.author IS NOT NULL AND p.deletedAt IS NULL AND p.pending = false AND p.hiddenAt IS NULL
             GROUP BY p.topic, p.author ORDER BY last DESC',
        )->setParameter('topics', array_keys($authors))->getArrayResult();

        $ids = [];
        foreach ($rows as $row) {
            $topicId = (int) $row['topic'];
            $memberId = (int) $row['member'];
            if ($memberId !== $authors[$topicId]?->getId() && \count($ids[$topicId] ?? []) < $limit - 1) {
                $ids[$topicId][] = $memberId;
            }
        }
        $members = [];
        $wanted = array_merge([], ...array_values($ids));
        if ([] !== $wanted) {
            /** @var list<CommunityMember> $found */
            $found = $this->getEntityManager()->createQuery('SELECT m, u FROM App\Entity\CommunityMember m LEFT JOIN m.user u WHERE m.id IN (:ids)')
                ->setParameter('ids', array_unique($wanted))->getResult();
            foreach ($found as $member) {
                $members[(int) $member->getId()] = $member;
            }
        }

        $posters = [];
        foreach ($authors as $topicId => $author) {
            $list = null !== $author && !$author->isDeleted() ? [$author] : [];
            foreach ($ids[$topicId] ?? [] as $id) {
                if (isset($members[$id]) && !$members[$id]->isDeleted()) {
                    $list[] = $members[$id];
                }
            }
            $posters[$topicId] = $list;
        }

        return $posters;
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
