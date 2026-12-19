<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityMember;
use App\Entity\CommunityTopic;
use App\Entity\User;
use App\Enum\Feature;
use App\Repository\CommunityMemberRepository;
use App\Repository\CommunityNotificationRepository;
use App\Repository\CommunityTopicRepository;
use App\Repository\PublicSettingsRepository;
use App\Service\Features;
use Symfony\Contracts\Service\ResetInterface;

/**
 * All forums an account takes part in (one forum profile per organization), for the overview on "Heute",
 * the menu and the switch between forums. Forums that are switched off are left out.
 */
final class CommunityForums implements ResetInterface
{
    /** @var array<int, list<ForumSummary>> user id => forums without numbers (asked by menu and listener on every page) */
    private array $cache = [];

    public function __construct(
        private readonly CommunityMemberRepository $members,
        private readonly PublicSettingsRepository $settings,
        private readonly CommunityContext $context,
        private readonly CommunityTopicRepository $topics,
        private readonly CommunityNotificationRepository $notifications,
        private readonly Features $features,
    ) {
    }

    /**
     * Account that only takes part in forums (parents): no organization, at least one forum.
     * The app then shows the forums instead of the areas of an organization.
     */
    public function isForumOnly(User $user): bool
    {
        return !$this->features->hasOrganization($user) && [] !== $this->forUser($user);
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    /**
     * Forums of the account, the one used last first. With $counts the numbers of new and unread topics and
     * notifications and a few of those topics (one viewer per forum: people rarely have more than a few).
     *
     * @return list<ForumSummary>
     */
    public function forUser(User $user, bool $counts = false, int $topics = 3): array
    {
        $key = (int) $user->getId();
        if (!$counts && isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $members = $this->members->findAllForUser($user);
        usort($members, static fn (CommunityMember $a, CommunityMember $b): int => ($b->getLastSeenAt() ?? $b->getCreatedAt()) <=> ($a->getLastSeenAt() ?? $a->getCreatedAt()));
        $unread = $counts ? $this->notifications->countUnreadByMember($members) : [];

        $list = [];
        foreach ($members as $member) {
            $organization = $member->getOrganization();
            $settings = $this->settings->findOneBy(['organization' => $organization]);
            // a taken-over internal forum counts for the members of the organization, also when nothing is public
            $internal = null !== $organization->getForumMergedAt() && null !== $organization->getMembership($user);
            if (null === $settings || null === $settings->getSlug() || (!$internal && (!$settings->offers('forum') || !$organization->hasFeature(Feature::PublicPage)))) {
                continue;
            }
            if (!$counts) {
                $list[] = new ForumSummary($settings, $member);
                continue;
            }
            $viewer = $this->context->viewerFor($settings, $user, $member);
            $list[] = new ForumSummary(
                $settings,
                $member,
                $this->topics->countNew($viewer),
                $this->topics->countUnread($viewer),
                $unread[(int) $member->getId()] ?? 0,
                $this->latest($viewer, $topics),
            );
        }

        if (!$counts) {
            $this->cache[$key] = $list;
        }

        return $list;
    }

    /**
     * Unread topics first, then new ones.
     *
     * @return list<CommunityTopic>
     */
    private function latest(Viewer $viewer, int $limit): array
    {
        if ($limit < 1) {
            return [];
        }
        $found = [];
        foreach ([$this->topics->unread($viewer, null, 1), $this->topics->new($viewer, null, 1)] as $page) {
            foreach ($page as $topic) {
                $found[(int) $topic->getId()] ??= $topic;
                if (\count($found) >= $limit) {
                    return array_values($found);
                }
            }
        }

        return array_values($found);
    }
}
