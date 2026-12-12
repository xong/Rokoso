<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\Theme;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Colour scheme switch (light, dark, like the operating system).
 * Public pages remember the choice of the visitor in a cookie (overrides the scheme of the organization),
 * in the app it is the profile setting. The theme-switch controller applies it at once and sends the same forms by fetch.
 */
final class ThemeController extends AbstractController
{
    public const string COOKIE = 'public_theme';

    #[Route('/p/{slug<[a-z0-9-]+>}/farbschema', name: 'public_theme', methods: ['POST'])]
    public function public(Request $request, string $slug): Response
    {
        $theme = Theme::tryFrom($request->request->getString('theme'));
        $response = $this->back($request, $this->generateUrl('public_home', ['slug' => $slug]));
        if (null !== $theme) {
            // read by JavaScript as well, therefore not httpOnly; nothing secret in it
            $response->headers->setCookie(Cookie::create(self::COOKIE, $theme->value, new \DateTimeImmutable('+1 year'), '/p', null, $request->isSecure(), false, false, Cookie::SAMESITE_LAX));
        }

        return $response;
    }

    #[Route('/profile/theme', name: 'profile_theme', methods: ['POST'])]
    public function profile(Request $request, #[CurrentUser] User $user, EntityManagerInterface $em): Response
    {
        $theme = Theme::tryFrom($request->request->getString('theme'));
        if (null !== $theme && $this->isCsrfTokenValid('theme', $request->request->getString('_token'))) {
            $user->setTheme($theme);
            $em->flush();
        }
        if (str_contains($request->headers->get('Accept', ''), 'application/json')) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        return $this->back($request, $this->generateUrl('profile_edit'));
    }

    /** Back to the page with the switch; only paths on this site (no open redirect). */
    private function back(Request $request, string $fallback): RedirectResponse
    {
        $back = $request->request->getString('back');

        return $this->redirect(str_starts_with($back, '/') && !str_starts_with($back, '//') && !str_contains($back, '\\') ? $back : $fallback);
    }
}
