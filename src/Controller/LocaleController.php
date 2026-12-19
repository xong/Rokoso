<?php

declare(strict_types=1);

namespace App\Controller;

use App\Locale\Locales;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Language switcher of the pages for parents: remembers the choice in a cookie and goes back.
 */
final class LocaleController extends AbstractController
{
    #[Route('/language', name: 'locale_switch', methods: ['POST'])]
    public function switch(Request $request): Response
    {
        $back = $request->request->getString('back');
        $response = $this->redirect(str_starts_with($back, '/') && !str_starts_with($back, '//') && !str_contains($back, '\\') ? $back : $this->generateUrl('app_login'));
        $locale = $request->request->getString('locale');
        if (Locales::isSupported($locale)) {
            $response->headers->setCookie(Cookie::create(Locales::COOKIE, $locale, new \DateTimeImmutable('+1 year'), '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX));
        }

        return $response;
    }
}
