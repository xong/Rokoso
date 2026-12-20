<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Organization;
use App\Entity\User;
use App\Repository\OrganizationRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Menu by use: areas without any content in the user's organizations (or, for "Gemerkt", without own entries) go
 * under "Weitere Bereiche" until something is created there. A personal setting per item overrides this
 * ({@see User::getNavLayout()}, page "Profil → Menü").
 */
final class NavUsage implements ResetInterface
{
    public const string SHOW = 'show';
    public const string MORE = 'more';

    /**
     * Menu items (routes) that follow their use, with the check: SQL condition on its table, :orgs = the user's
     * organizations, :user = the user.
     *
     * @var array<string, string>
     */
    private const array CHECKS = [
        'task_index' => "SELECT 1 FROM calendar_item WHERE type = 'task' AND (organization_id IN (:orgs) OR project_id IN (SELECT id FROM project WHERE organization_id IN (:orgs)))",
        'meeting_index' => 'SELECT 1 FROM meeting WHERE organization_id IN (:orgs) OR project_id IN (SELECT id FROM project WHERE organization_id IN (:orgs))',
        'resolution_index' => 'SELECT 1 FROM resolution WHERE organization_id IN (:orgs) OR project_id IN (SELECT id FROM project WHERE organization_id IN (:orgs))',
        'poll_index' => 'SELECT 1 FROM poll WHERE organization_id IN (:orgs) OR project_id IN (SELECT id FROM project WHERE organization_id IN (:orgs))',
        'survey_index' => 'SELECT 1 FROM survey WHERE organization_id IN (:orgs)',
        'project_index' => 'SELECT 1 FROM project WHERE organization_id IN (:orgs)',
        'wiki_index' => 'SELECT 1 FROM wiki_page WHERE organization_id IN (:orgs)',
        'shelf_index' => 'SELECT 1 FROM shelf_item WHERE owner_id = :user',
    ];

    /** Items that always stay in the menu and cannot be moved (start page, administration, help). */
    public const array FIXED = ['home', 'organization_index', 'help_index', 'platform_users'];

    /** @var array<int, list<string>> unused routes per user id, for one request */
    private array $unused = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly OrganizationRepository $organizations,
    ) {
    }

    public function reset(): void
    {
        $this->unused = [];
    }

    /** Whether the item follows its use (offers "automatisch" in the profile). */
    public static function isAutomatic(string $route): bool
    {
        return isset(self::CHECKS[$route]);
    }

    /** Whether the item goes under "Weitere Bereiche" for the user. */
    public function isInMore(User $user, string $route): bool
    {
        if (\in_array($route, self::FIXED, true)) {
            return false;
        }

        return match ($user->getNavLayout()[$route] ?? null) {
            self::SHOW => false,
            self::MORE => true,
            default => \in_array($route, $this->unusedRoutes($user), true),
        };
    }

    /**
     * Routes of automatic items without content, all in one query.
     *
     * @return list<string>
     */
    public function unusedRoutes(User $user): array
    {
        $id = (int) $user->getId();
        if (isset($this->unused[$id])) {
            return $this->unused[$id];
        }

        $orgs = array_map(static fn (Organization $o): int => (int) $o->getId(), $this->organizations->findForUser($user));
        $columns = [];
        foreach (self::CHECKS as $route => $sql) {
            $columns[] = 'EXISTS('.$sql.') AS '.$route;
        }
        /** @var array<string, int|string> $row */
        $row = $this->connection->fetchAssociative(
            'SELECT '.implode(', ', $columns),
            // IN () is invalid SQL: 0 matches no organization
            ['orgs' => [] === $orgs ? [0] : $orgs, 'user' => $id],
            ['orgs' => ArrayParameterType::INTEGER],
        ) ?: [];

        return $this->unused[$id] = array_values(array_filter(array_keys(self::CHECKS), static fn (string $route): bool => 0 === (int) ($row[$route] ?? 0)));
    }
}
