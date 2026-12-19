<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Locale\Locales;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Pages for parents in their language: the choice from the switcher (cookie), else the browser's preferred language.
 * Runs after routing (32) and before Symfony's LocaleListener (16), which applies the _locale attribute.
 */
#[AsEventListener(KernelEvents::REQUEST, priority: 20)]
final readonly class LocaleListener
{
    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!Locales::appliesTo((string) $request->attributes->get('_route', '')) || $request->attributes->has('_locale')) {
            return;
        }
        $chosen = $request->cookies->getString(Locales::COOKIE);
        $locale = Locales::isSupported($chosen) ? $chosen : $request->getPreferredLanguage(array_keys(Locales::SUPPORTED));
        $request->attributes->set('_locale', $locale ?? 'de');
    }
}
