<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\FacilityReport;
use App\Entity\Membership;
use App\Entity\User;
use App\Enum\Feature;
use App\Service\Features;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FacilityReport>
 */
class FacilityReportRepository extends ServiceEntityRepository
{
    /** Processed reports are deleted after this time (the result lives on in the seats of the facility). */
    public const string KEEP_PROCESSED = '-30 days';

    public function __construct(ManagerRegistry $registry, private readonly Features $features)
    {
        parent::__construct($registry, FacilityReport::class);
    }

    /**
     * Reports waiting for someone who keeps the facilities (full members, like the facilities themselves).
     *
     * @return list<FacilityReport>
     */
    public function findPending(User $user): array
    {
        /* @var list<FacilityReport> */
        return $this->createQueryBuilder('r')
            ->addSelect('f', 'o')
            ->join('r.facility', 'f')
            ->join('f.organization', 'o')
            ->join(Membership::class, 'm', 'ON', 'm.organization = o AND m.user = :viewer AND '.Membership::fullDql('m'))
            ->andWhere('r.processedAt IS NULL')
            ->andWhere($this->features->dql('o.id', Feature::Facilities))
            ->andWhere($this->features->dql('o.id', Feature::Contacts))
            ->setParameter('viewer', $user)
            ->orderBy('r.createdAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /** Deletes reports processed before the given time; returns how many. */
    public function deleteProcessedBefore(\DateTimeImmutable $before): int
    {
        return (int) $this->createQueryBuilder('r')
            ->delete()
            ->andWhere('r.processedAt < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->execute();
    }
}
