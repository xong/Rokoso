<?php

declare(strict_types=1);

namespace App\Repository;

use App\Community\Viewer;
use App\Entity\CommunityCategory;
use App\Entity\Organization;
use App\Enum\CommunityAccess;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CommunityCategory>
 */
class CommunityCategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CommunityCategory::class);
    }

    /**
     * @return list<CommunityCategory>
     */
    public function findForOrganization(Organization $organization, bool $groups = true): array
    {
        $qb = $this->createQueryBuilder('c')
            ->andWhere('c.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('c.position', \SortDirection::Ascending)
            ->addOrderBy('c.name', \SortDirection::Ascending);
        // the categories of closed groups belong to their group (not managed in the category list)
        if (!$groups) {
            $qb->andWhere('c.access <> :group')->setParameter('group', CommunityAccess::Group);
        }

        /* @var list<CommunityCategory> */
        return $qb->getQuery()->getResult();
    }

    /**
     * Categories the viewer may read, in their order.
     *
     * @return list<CommunityCategory>
     */
    public function findReadable(Viewer $viewer): array
    {
        return array_values(array_filter($this->findForOrganization($viewer->getOrganization()), $viewer->canRead(...)));
    }

    public function findBySlug(Organization $organization, string $slug): ?CommunityCategory
    {
        return $this->findOneBy(['organization' => $organization, 'slug' => $slug]);
    }

    /**
     * A new forum starts with one public category so topics can be created right away (not flushed).
     */
    public function ensureDefault(Organization $organization, string $name, string $slug): void
    {
        if ([] !== $this->findForOrganization($organization)) {
            return;
        }
        $category = (new CommunityCategory($organization))->setName($name)->setSlug($slug);
        $this->getEntityManager()->persist($category);
    }

    public function nextPosition(Organization $organization): int
    {
        return 1 + (int) $this->createQueryBuilder('c')
            ->select('MAX(c.position)')
            ->andWhere('c.organization = :organization')
            ->setParameter('organization', $organization)
            ->getQuery()->getSingleScalarResult();
    }
}
