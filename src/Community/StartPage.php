<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\User;

/**
 * Where an account lands after signing in and when opening the app (User::$startPage): automatically "Heute" –
 * without organization the own forum –, all forums or one forum. People who are both in a parents' council and
 * a parent in a school forum choose here.
 */
final readonly class StartPage
{
    public const string FORUMS = 'forums';
    private const string FORUM = 'forum:';

    public function __construct(private CommunityForums $forums)
    {
    }

    /**
     * Choices for the profile: label => stored value (null = automatic); empty without a forum profile.
     *
     * @return array<string, string|null>
     */
    public function choices(User $user): array
    {
        $forums = $this->forums->forUser($user);
        if ([] === $forums) {
            return [];
        }
        $choices = ['profile.start.auto' => null, 'profile.start.forums' => self::FORUMS];
        foreach ($forums as $forum) {
            $choices[$forum->getOrganization()->getName()] = self::FORUM.$forum->getOrganization()->getId();
        }

        return $choices;
    }

    /**
     * Route and parameters of the chosen page; null = automatic (also when the forum is no longer the account's).
     *
     * @return array{string, array<string, string>}|null
     */
    public function route(User $user): ?array
    {
        $page = $user->getStartPage();
        if (null === $page || !\in_array($page, $this->choices($user), true)) {
            return null;
        }
        if (self::FORUMS === $page) {
            return ['home_forums', []];
        }
        foreach ($this->forums->forUser($user) as $forum) {
            if (self::FORUM.$forum->getOrganization()->getId() === $page) {
                return ['community_index', ['slug' => $forum->getSlug()]];
            }
        }

        return null;
    }
}
