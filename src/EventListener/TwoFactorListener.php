<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Membership;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Organizations may require two-factor login for admins or all members (`Organization::$twoFactorPolicy`). Until it is
 * set up, the pages of the organizations lead to its setup; profile, help, forums and logout stay open.
 */
final readonly class TwoFactorListener
{
    public function __construct(
        private Security $security,
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /** After the firewall (priority 8), like ForumOnlyListener */
    #[AsEventListener(KernelEvents::REQUEST, priority: 4)]
    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $route = (string) $event->getRequest()->attributes->get('_route');
        if ('home' !== $route && !ForumOnlyListener::isOrganizationRoute($route) && !str_starts_with($route, 'organization_')) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || $user->isTotpAuthenticationEnabled()) {
            return;
        }
        if ([] === $this->requiring($user)) {
            return;
        }
        // the setup page names the organizations
        $event->setResponse(new RedirectResponse($this->urls->generate('profile_2fa_setup')));
    }

    /**
     * Names of the organizations that require two-factor login from the user.
     *
     * @return list<string>
     */
    public function requiring(User $user): array
    {
        $names = [];
        foreach ($this->em->getRepository(Membership::class)->findBy(['user' => $user]) as $membership) {
            if ($membership->isActive() && $membership->getOrganization()->requiresTwoFactor($membership)) {
                $names[] = $membership->getOrganization()->getName();
            }
        }

        return $names;
    }
}
