<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CommunityMember;
use App\Entity\CommunityNotification;
use App\Enum\CommunityNotificationType;
use App\Enum\NotificationEmail;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CommunityNotification>
 */
class CommunityNotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CommunityNotification::class);
    }

    /**
     * @return list<CommunityNotification>
     */
    public function forMember(CommunityMember $member, int $limit = 60): array
    {
        /* @var list<CommunityNotification> */
        return $this->createQueryBuilder('n')
            ->addSelect('p', 't', 'a')
            ->join('n.post', 'p')
            ->join('p.topic', 't')
            ->leftJoin('n.actor', 'a')
            ->andWhere('n.member = :member')
            ->setParameter('member', $member)
            ->orderBy('n.createdAt', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    public function countUnread(CommunityMember $member): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->andWhere('n.member = :member')
            ->andWhere('n.readAt IS NULL')
            ->setParameter('member', $member)
            ->getQuery()->getSingleScalarResult();
    }

    public function markAllRead(CommunityMember $member): void
    {
        $this->createQueryBuilder('n')
            ->update()
            ->set('n.readAt', ':now')
            ->andWhere('n.member = :member')
            ->andWhere('n.readAt IS NULL')
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('member', $member)
            ->getQuery()->execute();
    }

    /** Reading the topic also reads its notifications. */
    public function markReadUpTo(CommunityMember $member, int $topicId, int $number): void
    {
        $ids = $this->getEntityManager()->createQuery(
            'SELECT n.id FROM App\Entity\CommunityNotification n JOIN n.post p WHERE n.member = :member AND n.readAt IS NULL AND IDENTITY(p.topic) = :topic AND p.number <= :number',
        )->setParameter('member', $member)->setParameter('topic', $topicId)->setParameter('number', $number)->getSingleColumnResult();
        if ([] !== $ids) {
            $this->getEntityManager()->createQuery('UPDATE App\Entity\CommunityNotification n SET n.readAt = :now WHERE n.id IN (:ids)')
                ->setParameter('now', new \DateTimeImmutable())->setParameter('ids', $ids)->execute();
        }
    }

    /**
     * Members with unread notifications that were not mailed yet and want email.
     *
     * @return list<CommunityMember>
     */
    public function membersWithUnmailed(): array
    {
        /* @var list<CommunityMember> */
        return $this->getEntityManager()->createQuery(
            'SELECT DISTINCT m FROM App\Entity\CommunityMember m JOIN App\Entity\CommunityNotification n ON n.member = m
             WHERE n.emailedAt IS NULL AND n.readAt IS NULL AND n.type <> :like AND m.email <> :off AND m.deletedAt IS NULL',
        )->setParameter('like', CommunityNotificationType::Like)->setParameter('off', NotificationEmail::Off)->getResult();
    }

    /**
     * Unread, not yet mailed notifications (without likes), optionally only those older than $before.
     *
     * @return list<CommunityNotification>
     */
    public function unmailed(CommunityMember $member, ?\DateTimeImmutable $before = null): array
    {
        $qb = $this->createQueryBuilder('n')
            ->addSelect('p', 't')
            ->join('n.post', 'p')
            ->join('p.topic', 't')
            ->andWhere('n.member = :member')
            ->andWhere('n.emailedAt IS NULL')
            ->andWhere('n.readAt IS NULL')
            ->andWhere('n.type <> :like')
            ->setParameter('member', $member)
            ->setParameter('like', CommunityNotificationType::Like)
            ->orderBy('n.createdAt', \SortDirection::Ascending);
        if (null !== $before) {
            $qb->andWhere('n.createdAt <= :before')->setParameter('before', $before);
        }

        /* @var list<CommunityNotification> */
        return $qb->getQuery()->getResult();
    }
}
