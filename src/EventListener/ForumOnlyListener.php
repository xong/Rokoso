<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Community\CommunityForums;
use App\Entity\User;
use App\Enum\Feature;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Accounts that only take part in forums (parents, {@see CommunityForums::isForumOnly()}) have no use for the
 * areas of an organization: those pages lead to the overview of their forums instead of empty lists.
 */
final readonly class ForumOnlyListener
{
    /** Pages besides the areas of {@see Feature::routePrefixes()} that only make sense within an organization */
    private const array PREFIXES = ['mail_', 'notification_index', 'shelf_index', 'search', 'calendar_item_', 'confidential_', 'organization_index'];

    public function __construct(
        private CommunityForums $forums,
        private Security $security,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /** After the firewall (priority 8), so the user is known */
    #[AsEventListener(KernelEvents::REQUEST, priority: 4)]
    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $route = (string) $event->getRequest()->attributes->get('_route');
        if (!self::isOrganizationRoute($route)) {
            return;
        }
        $user = $this->security->getUser();
        if ($user instanceof User && $this->forums->isForumOnly($user)) {
            $event->setResponse(new RedirectResponse($this->urls->generate('home_forums')));
        }
    }

    /** Pages of the areas of an organization (also used by TwoFactorListener). */
    public static function isOrganizationRoute(string $route): bool
    {
        if ('' === $route) {
            return false;
        }
        if (null !== Feature::forRoute($route)) {
            return true;
        }
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($route, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
