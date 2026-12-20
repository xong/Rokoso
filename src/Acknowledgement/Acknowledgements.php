<?php

declare(strict_types=1);

namespace App\Acknowledgement;

use App\Entity\Acknowledgeable;
use App\Entity\Acknowledgement;
use App\Entity\CommunityTopic;
use App\Entity\ForumTopic;
use App\Entity\User;
use App\Enum\CommunityAccess;
use App\Enum\NotificationType;
use App\Notification\NotificationCenter;
use App\Repository\AcknowledgementRepository;
use App\Repository\OrganizationRepository;
use App\Repository\PublicSettingsRepository;
use App\Security\Voter\CommunityTopicVoter;
use App\Security\Voter\ForumVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * "Zur Kenntnis nehmen": the author of a topic asks all members of the organization to confirm that they have read
 * it; everybody sees who has confirmed and who is missing. Works for topics of the internal forum and internal topics
 * of the merged forum (category access "organization").
 */
final readonly class Acknowledgements
{
    private const int PENDING_LIMIT = 10;

    public function __construct(
        private EntityManagerInterface $em,
        private AcknowledgementRepository $acknowledgements,
        private OrganizationRepository $organizations,
        private PublicSettingsRepository $publicSettings,
        private NotificationCenter $notifications,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /** Whether a confirmation can be requested for the topic (internal topics only). */
    public static function supports(Acknowledgeable $topic): bool
    {
        return !$topic instanceof CommunityTopic || $topic->isInternal();
    }

    /**
     * Who is asked: the members of the organization (guests and former members not).
     *
     * @return list<User>
     */
    public function audience(Acknowledgeable $topic): array
    {
        return $topic->getOrganization()->getMembers();
    }

    /**
     * @return array{confirmed: list<Acknowledgement>, missing: list<User>, total: int}
     */
    public function status(Acknowledgeable $topic): array
    {
        $audience = $this->audience($topic);
        $confirmed = array_values(array_filter($this->acknowledgements->forTopic($topic), static fn (Acknowledgement $a): bool => \in_array($a->getUser(), $audience, true)));
        $done = array_map(static fn (Acknowledgement $a): User => $a->getUser(), $confirmed);
        $missing = array_values(array_filter($audience, static fn (User $u): bool => !\in_array($u, $done, true)));
        usort($missing, static fn (User $a, User $b): int => strcasecmp($a->getName(), $b->getName()));

        return ['confirmed' => $confirmed, 'missing' => $missing, 'total' => \count($audience)];
    }

    public function confirmation(User $user, Acknowledgeable $topic): ?Acknowledgement
    {
        return $this->acknowledgements->findFor($user, $topic);
    }

    public function confirm(User $user, Acknowledgeable $topic): void
    {
        if ($topic->isAcknowledgeRequired() && null === $this->confirmation($user, $topic)) {
            $this->em->persist(new Acknowledgement($user, $topic));
        }
    }

    /**
     * Action from the box on the topic page; returns the flash message, null if not allowed.
     * request/stop/remind need $manage (author or moderation), confirm only membership.
     */
    public function handle(Acknowledgeable $topic, User $user, string $action, bool $manage): ?string
    {
        if (!self::supports($topic) || ('confirm' !== $action && !$manage)) {
            return null;
        }
        switch ($action) {
            case 'request':
                if (!$topic->isAcknowledgeRequired()) {
                    $topic->setAcknowledgeRequired(true);
                    $this->request($topic, $user);
                }

                return 'acknowledge.requested_flash';
            case 'stop':
                $topic->setAcknowledgeRequired(false);

                return 'acknowledge.stopped_flash';
            case 'remind':
                $this->request($topic, $user, true);

                return 'acknowledge.reminded_flash';
            default:
                $this->confirm($user, $topic);

                return 'acknowledge.confirmed_flash';
        }
    }

    /** Asks the members (when the request is switched on); with $onlyMissing a reminder to who has not confirmed. */
    public function request(Acknowledgeable $topic, User $actor, bool $onlyMissing = false): int
    {
        $recipients = $onlyMissing ? $this->status($topic)['missing'] : $this->audience($topic);

        return \count($this->notifications->notify($recipients, NotificationType::Acknowledge, $topic->getTitle(),
            $this->url($topic).'#acknowledge', $actor,
            $topic instanceof CommunityTopic ? [CommunityTopicVoter::INTERNAL, $topic] : [ForumVoter::VIEW, $topic]));
    }

    public function url(Acknowledgeable $topic): string
    {
        return $topic instanceof CommunityTopic
            ? $this->urls->generate('community_topic', ['slug' => $this->publicSettings->forOrganization($topic->getOrganization())->getSlug(), 'id' => $topic->getId()])
            : $this->urls->generate('forum_topic_show', ['id' => $topic->getId()]);
    }

    /**
     * Topics in the user's organizations still waiting for their confirmation, newest first (for "Heute").
     *
     * @return list<array{topic: Acknowledgeable, url: string}>
     */
    public function pendingFor(User $user): array
    {
        $orgs = $this->organizations->findForUser($user);
        if ([] === $orgs) {
            return [];
        }
        /** @var list<ForumTopic> $forum */
        $forum = $this->em->createQueryBuilder()->select('t')->from(ForumTopic::class, 't')
            ->join('t.board', 'b')
            ->andWhere('t.acknowledgeRequired = true AND b.organization IN (:orgs)')
            ->setParameter('orgs', $orgs)
            ->orderBy('t.createdAt', \SortDirection::Descending)
            ->setMaxResults(self::PENDING_LIMIT)->getQuery()->getResult();
        /** @var list<CommunityTopic> $community */
        $community = $this->em->createQueryBuilder()->select('t')->from(CommunityTopic::class, 't')
            ->join('t.category', 'c')
            ->andWhere('t.acknowledgeRequired = true AND t.deletedAt IS NULL AND c.access = :access AND c.organization IN (:orgs)')
            ->setParameter('access', CommunityAccess::Organization)
            ->setParameter('orgs', $orgs)
            ->orderBy('t.createdAt', \SortDirection::Descending)
            ->setMaxResults(self::PENDING_LIMIT)->getQuery()->getResult();

        $done = [
            'forumTopic' => $this->acknowledgements->confirmedIds($user, $forum, 'forumTopic'),
            'communityTopic' => $this->acknowledgements->confirmedIds($user, $community, 'communityTopic'),
        ];
        $pending = [];
        foreach ([...$forum, ...$community] as $topic) {
            if (!\in_array($topic->getId(), $done[AcknowledgementRepository::field($topic)], true)
                && \in_array($user, $this->audience($topic), true)) {
                $pending[] = $topic;
            }
        }
        usort($pending, static fn (ForumTopic|CommunityTopic $a, ForumTopic|CommunityTopic $b): int => $b->getCreatedAt() <=> $a->getCreatedAt());

        return array_map(fn (Acknowledgeable $t): array => ['topic' => $t, 'url' => $this->url($t)], \array_slice($pending, 0, self::PENDING_LIMIT));
    }
}
