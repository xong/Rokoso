<?php

declare(strict_types=1);

namespace App\Controller;

use App\Asset\PublicFiles;
use App\Community\CommunityForums;
use App\Entity\User;
use App\Enum\Theme;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Installable web app: manifest, service worker and offline page.
 */
final class PwaController extends AbstractController
{
    /** Light page background and dark --color-surface (app.css, like the bottom bar above the phone buttons). */
    private const string BACKGROUND_LIGHT = '#f9f9f9';
    private const string BACKGROUND_DARK = '#161616';

    /**
     * Colors follow the person's color scheme: Android paints the bar of the phone buttons in the background color,
     * a light one stays light in dark mode. "System" adds the dark variant for browsers that know user_preferences.
     */
    #[Route('/manifest.webmanifest', name: 'pwa_manifest')]
    public function manifest(TranslatorInterface $translator, PublicFiles $files, CommunityForums $forums): JsonResponse
    {
        $user = $this->getUser();
        $theme = $user instanceof User ? $user->getTheme() : Theme::System;
        $colors = [
            'background_color' => Theme::Dark === $theme ? self::BACKGROUND_DARK : self::BACKGROUND_LIGHT,
            'theme_color' => '#417230',
        ];
        if (Theme::System === $theme) {
            $colors['user_preferences'] = ['color_scheme' => ['dark' => ['background_color' => self::BACKGROUND_DARK]]];
        }
        $response = new JsonResponse([
            'name' => $translator->trans('app.name'),
            'short_name' => $translator->trans('app.name'),
            'description' => $translator->trans('pwa.description'),
            'lang' => 'de',
            // id keeps installed apps the same app since start_url changed from "/" to "/start" (start page of the profile)
            'id' => '/',
            'start_url' => $this->generateUrl('start'),
            'scope' => '/',
            'display' => 'standalone',
            ...$colors,
            'icons' => [
                ['src' => $files->url('/app-icons/icon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml'],
                ['src' => $files->url('/app-icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => $files->url('/app-icons/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => $files->url('/app-icons/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => $this->shortcuts($user, $translator, $forums),
            // "Share" from other apps (see ShareTargetController)
            'share_target' => [
                'action' => $this->generateUrl('share_target_receive'),
                'method' => 'POST',
                'enctype' => 'multipart/form-data',
                'params' => [
                    'title' => 'title',
                    'text' => 'text',
                    'url' => 'url',
                    'files' => [['name' => 'files', 'accept' => ['*/*']]],
                ],
            ],
        ]);
        $response->headers->set('Content-Type', 'application/manifest+json');
        // differs per person (color scheme)
        $response->setPrivate();
        $response->setVary('Cookie');

        return $response;
    }

    /**
     * Long press on the app icon: for parents without an organization their forums (at most four, the manifest
     * is read when installing and now and then later), otherwise inbox, calendar, compose and the forums.
     *
     * @return list<array{name: string, url: string}>
     */
    private function shortcuts(?object $user, TranslatorInterface $translator, CommunityForums $forums): array
    {
        $own = [];
        if ($user instanceof User) {
            foreach ($forums->forUser($user) as $forum) {
                $own[] = ['name' => $forum->getOrganization()->getName(), 'url' => $this->generateUrl('community_index', ['slug' => $forum->getSlug()])];
            }
            if ($forums->isForumOnly($user)) {
                return \array_slice($own, 0, 4);
            }
        }

        return \array_slice([
            ['name' => $translator->trans('nav.mail_inbox'), 'url' => $this->generateUrl('mail_inbox')],
            ['name' => $translator->trans('nav.calendar'), 'url' => $this->generateUrl('calendar_month')],
            ['name' => $translator->trans('nav.mail_compose'), 'url' => $this->generateUrl('mail_compose')],
            ...$own,
        ], 0, 4);
    }

    /**
     * Served from the root so the worker's scope covers the whole app.
     */
    #[Route('/sw.js', name: 'pwa_service_worker')]
    public function serviceWorker(Packages $packages, PublicFiles $files): Response
    {
        // new cache name on every JS/CSS/icon change: the browser installs the worker again and drops old files
        $version = substr(hash('xxh128', $packages->getUrl('build/app.js').$packages->getUrl('styles/app.css').$files->url('/app-icons/icon-192.png')), 0, 10);
        $response = $this->render('pwa/sw.js.twig', ['cache_version' => $version]);
        $response->headers->set('Content-Type', 'application/javascript');
        $response->headers->set('Cache-Control', 'no-cache');

        return $response;
    }

    #[Route('/offline', name: 'pwa_offline')]
    public function offline(): Response
    {
        return $this->render('pwa/offline.html.twig');
    }
}
