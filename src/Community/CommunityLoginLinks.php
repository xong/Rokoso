<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\PublicSettings;
use App\Entity\User;
use App\Service\SystemMailer;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sign-in links for the public forum: random token, only its hash is kept (one hour, single use).
 * The link leads to a page with a button, so mail scanners that open links do not use it up.
 * A sign-up only becomes an account when its link is used (no accounts for addresses nobody confirmed).
 *
 * @phpstan-type Profile array{username: string, name: ?string, notify: bool}
 * @phpstan-type LinkData array{user: ?int, email: string, slug: string, profile: Profile|null}
 */
final readonly class CommunityLoginLinks
{
    public const int LIFETIME = 3600;
    public const int RESEND_AFTER = 60;

    public function __construct(
        private CacheItemPoolInterface $cache,
        private SystemMailer $mailer,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /** Sign-in link for an existing account. */
    public function send(PublicSettings $settings, User $user): void
    {
        $this->issue($settings, $user->getEmail(), $user->getName(), $user->getId(), null);
    }

    /**
     * Confirmation link of a sign-up: the account and the forum profile are created when it is used.
     *
     * @param Profile $profile
     */
    public function sendSignup(PublicSettings $settings, string $email, array $profile): void
    {
        $this->issue($settings, $email, $profile['name'], null, $profile);
    }

    /**
     * @return LinkData|null
     */
    public function peek(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $item = $this->cache->getItem($this->key($token));
        /** @var LinkData|null $data */
        $data = $item->isHit() ? $item->get() : null;

        return \is_array($data) ? $data : null;
    }

    /**
     * @return LinkData|null
     */
    public function consume(string $token): ?array
    {
        $data = $this->peek($token);
        if (null !== $data) {
            $this->cache->deleteItem($this->key($token));
        }

        return $data;
    }

    /**
     * @param Profile|null $profile
     */
    private function issue(PublicSettings $settings, string $email, ?string $name, ?int $user, ?array $profile): void
    {
        $email = mb_strtolower(trim($email));
        // at most one mail per address and minute (the form answers the same either way)
        $throttle = $this->cache->getItem('community_link_sent_'.hash('sha256', $email));
        if ($throttle->isHit()) {
            return;
        }
        $throttle->set(true)->expiresAfter(self::RESEND_AFTER);
        $this->cache->save($throttle);

        $token = bin2hex(random_bytes(24));
        $item = $this->cache->getItem($this->key($token));
        $item->set(['user' => $user, 'email' => $email, 'slug' => (string) $settings->getSlug(), 'profile' => $profile]);
        $item->expiresAfter(self::LIFETIME);
        $this->cache->save($item);

        $organization = $settings->getOrganization()->getName();
        $signup = null !== $profile;
        $this->mailer->send($email, $signup ? 'community.mail.signup_subject' : 'community.mail.link_subject', 'community_link', [
            'subject_params' => ['%org%' => $organization],
            'organization' => $organization,
            'signup' => $signup,
            'url' => $this->urls->generate('community_link', ['slug' => $settings->getSlug(), 'token' => $token], UrlGeneratorInterface::ABSOLUTE_URL),
        ], $name);
    }

    private function key(string $token): string
    {
        return 'community_link_'.hash('sha256', $token);
    }
}
