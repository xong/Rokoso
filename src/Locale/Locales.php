<?php

declare(strict_types=1);

namespace App\Locale;

/**
 * Languages of the pages parents see (public pages, forum, forms, sign-in). The rest of the app stays German;
 * missing translations fall back to German. Content written by people is never translated automatically.
 */
final class Locales
{
    public const string COOKIE = 'locale';

    /**
     * Language of the app and of everything addressed to other people (notifications, mails to the organization,
     * stored notes): nobody's language is stored, so a parent's choice must not leak to the recipients.
     */
    public const string APP = 'de';

    /** Language code => its name in that language (shown like that in the switcher). */
    public const array SUPPORTED = ['de' => 'Deutsch', 'en' => 'English'];

    /** Routes (name prefixes) shown in the chosen language. */
    public const array ROUTE_PREFIXES = ['public_', 'community_', 'app_login', 'app_register', 'app_verify', 'app_forgot_password',
        'app_check_email', 'app_reset_password', 'join_', 'file_share_', 'legal', 'locale_switch'];

    public static function isSupported(string $locale): bool
    {
        return \array_key_exists($locale, self::SUPPORTED);
    }

    public static function appliesTo(string $route): bool
    {
        foreach (self::ROUTE_PREFIXES as $prefix) {
            if (str_starts_with($route, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
