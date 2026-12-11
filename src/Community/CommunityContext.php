<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityMember;
use App\Entity\Organization;
use App\Entity\PublicSettings;
use App\Entity\User;
use App\Enum\Feature;
use App\Repository\CommunityMemberRepository;
use App\Repository\PublicSettingsRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Finds the forum of a public page and who looks at it. While the forum is switched off, only the
 * administrators of the organization see it (preview).
 */
final readonly class CommunityContext
{
    public function __construct(
        private PublicSettingsRepository $settings,
        private CommunityMemberRepository $members,
        private Security $security,
        private EntityManagerInterface $em,
    ) {
    }

    public function viewer(string $slug): Viewer
    {
        $settings = $this->settings->findOneBy(['slug' => $slug]);
        if (null === $settings || !$settings->getOrganization()->hasFeature(Feature::PublicPage)) {
            throw new NotFoundHttpException();
        }
        $organization = $settings->getOrganization();
        $user = $this->user();
        $admin = null !== $user && $organization->isAdmin($user);
        if (!$settings->offers('forum') && !$admin) {
            throw new NotFoundHttpException();
        }
        $member = null === $user ? null : $this->members->findForUser($organization, $user);
        if (null !== $member && (null === $member->getLastSeenAt() || $member->getLastSeenAt() < new \DateTimeImmutable('-5 minutes'))) {
            $member->touch();
            $this->em->flush();
        }

        return new Viewer($settings, $member, $admin || ($member?->isModerator() ?? false), null !== $user, $admin);
    }

    /** The logged-in, active account (also without a forum profile). */
    public function account(): ?User
    {
        return $this->user();
    }

    public static function isModerator(CommunityMember $member): bool
    {
        return $member->isModerator() || $member->getOrganization()->isAdmin($member->getUser());
    }

    /**
     * New forum profile for a logged-in account. Members of the organization are known and start trusted.
     */
    public function join(PublicSettings $settings, User $user, string $username, ?string $name): CommunityMember
    {
        $organization = $settings->getOrganization();
        $member = (new CommunityMember($organization, $user))->setUsername($username)->setName($name);
        if (null !== $organization->getMembership($user)) {
            $member->setTrustLevel(1);
        }
        // a running suspension survives deleting the old profile
        foreach ($this->members->findBy(['organization' => $organization, 'user' => $user]) as $old) {
            if ($old->isSuspended()) {
                $member->suspend($old->getSuspendedUntil(), $old->getSuspendReason());
            }
        }
        $this->em->persist($member);

        return $member;
    }

    public function isUsernameFree(Organization $organization, string $username): bool
    {
        return null === $this->members->findByUsername($organization, $username);
    }

    private function user(): ?User
    {
        // not while the second factor is still missing
        if (!$this->security->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            return null;
        }
        $user = $this->security->getUser();

        return $user instanceof User && $user->isActive() ? $user : null;
    }
}
