<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Acknowledgeable;
use App\Entity\Acknowledgement;
use App\Entity\CommunityTopic;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Acknowledgement>
 */
final class AcknowledgementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Acknowledgement::class);
    }

    /** @return list<Acknowledgement> */
    public function forTopic(Acknowledgeable $topic): array
    {
        return $this->findBy([self::field($topic) => $topic], ['createdAt' => 'ASC']);
    }

    public function findFor(User $user, Acknowledgeable $topic): ?Acknowledgement
    {
        return $this->findOneBy(['user' => $user, self::field($topic) => $topic]);
    }

    /**
     * Ids of the given topics (of one kind) the user has confirmed.
     *
     * @param list<Acknowledgeable> $topics
     *
     * @return list<int>
     */
    public function confirmedIds(User $user, array $topics, string $field): array
    {
        if ([] === $topics) {
            return [];
        }

        return array_values(array_map('intval', $this->createQueryBuilder('a')
            ->select('IDENTITY(a.'.$field.')')
            ->andWhere('a.user = :user AND a.'.$field.' IN (:topics)')
            ->setParameter('user', $user)
            ->setParameter('topics', $topics)
            ->getQuery()
            ->getSingleColumnResult()));
    }

    public static function field(Acknowledgeable $topic): string
    {
        return $topic instanceof CommunityTopic ? 'communityTopic' : 'forumTopic';
    }
}
