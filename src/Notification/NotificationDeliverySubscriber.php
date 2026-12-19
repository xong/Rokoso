<?php

declare(strict_types=1);

namespace App\Notification;

use App\Locale\Locales;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Delivers notifications after the response has been sent (or the command has finished).
 * Runs after the other terminate listeners, so mail fetched on open is included. Always in the app's language, also
 * when a parent triggered it on an English page.
 */
final readonly class NotificationDeliverySubscriber
{
    public function __construct(private NotificationCenter $center, private LocaleSwitcher $locales)
    {
    }

    #[AsEventListener(KernelEvents::TERMINATE, priority: -100)]
    #[AsEventListener(ConsoleEvents::TERMINATE, priority: -100)]
    public function deliver(): void
    {
        $this->locales->runWithLocale(Locales::APP, $this->center->deliverPending(...));
    }
}
