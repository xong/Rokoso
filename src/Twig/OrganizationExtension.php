<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\JoinRequest;
use App\Entity\Organization;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Small lookups for the administration tabs of an organization.
 */
final readonly class OrganizationExtension
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** Open join requests (badge on the "Members" tab). */
    #[AsTwigFunction('organization_join_requests')]
    public function joinRequests(Organization $organization): int
    {
        return $this->em->getRepository(JoinRequest::class)->count(['organization' => $organization]);
    }
}
