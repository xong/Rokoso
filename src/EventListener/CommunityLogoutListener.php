<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Signing out in the public forum leads back there (?back=/p/…), not to the login of the app.
 */
final readonly class CommunityLogoutListener
{
    #[AsEventListener(priority: -10)]
    public function __invoke(LogoutEvent $event): void
    {
        $back = $event->getRequest()->query->getString('back');
        if (preg_match('#^/p/[a-z0-9-]+(/[A-Za-z0-9/_.-]*)?$#', $back) && !str_contains($back, '//')) {
            $event->setResponse(new RedirectResponse($back));
        }
    }
}
