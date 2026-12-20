<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityGroup;
use App\Entity\CommunityMember;
use App\Entity\CommunityNotification;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopicUser;
use App\Enum\CommunityAccess;
use App\Enum\CommunityNotificationType;
use App\Enum\CommunityWatch;
use App\Enum\PushCategory;
use App\Locale\Locales;
use App\Notification\NotificationCenter;
use App\Notification\PushMessage;
use App\Repository\CommunityGroupRepository;
use App\Repository\CommunityMemberRepository;
use App\Repository\CommunityPostRepository;
use App\Repository\CommunityTopicRepository;
use App\Repository\PublicSettingsRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Who in the public forum is notified about what (one notification per person and post, the most specific one wins:
 * mention, quote, answer, then "new post" for people watching the topic or, in a closed group, the group).
 * Bell and push right away (push in the category "Forum"), emails later via app:notify.
 *
 * In closed groups only active members are notified, and pushes name the group and the person but no topic
 * or text (they appear on lock screens).
 */
final readonly class CommunityNotifier
{
    /** @-mention of a user name; not inside email addresses */
    public const string MENTION = '/(?<![\w.@\/])@('.CommunityMember::USERNAME_PATTERN.')(?![\w\-])/iu';

    public function __construct(
        private EntityManagerInterface $em,
        private CommunityMemberRepository $members,
        private CommunityTopicRepository $topics,
        private CommunityPostRepository $posts,
        private CommunityGroupRepository $groups,
        private PublicSettingsRepository $settings,
        private NotificationCenter $center,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * A post became visible (written by a trusted person or approved).
     */
    public function posted(CommunityPost $post): void
    {
        $topic = $post->getTopic();
        $author = $post->getAuthor();
        $category = $topic->getCategory();
        /** @var array<int, array{CommunityMember, CommunityNotificationType}> $recipients */
        $recipients = [];
        $add = static function (?CommunityMember $member, CommunityNotificationType $type) use (&$recipients): void {
            if (null !== $member && null !== $member->getId() && !isset($recipients[$member->getId()])) {
                $recipients[$member->getId()] = [$member, $type];
            }
        };

        [$mentioned, $quoted] = self::names($post->getBody());
        foreach ($this->members->findByUsernames($topic->getOrganization(), $mentioned) as $member) {
            $add($member, \in_array($member->getUsername(), $quoted, true) ? CommunityNotificationType::Quote : CommunityNotificationType::Mention);
        }
        if (null !== $post->getReplyTo()) {
            $add($this->posts->findByNumber($topic, $post->getReplyTo())?->getAuthor(), CommunityNotificationType::Reply);
        }
        foreach ($this->topics->watchers($topic) as $member) {
            $add($member, CommunityNotificationType::Posted);
        }
        // a closed group is watched as a whole, like a messenger group
        if (CommunityAccess::Group === $category->getAccess()) {
            foreach ($this->groups->activeMembers($category) as $membership) {
                // a topic muted on its own stays quiet
                if (CommunityWatch::Watching === $membership->getLevel()
                    && CommunityWatch::Muted !== $this->topics->topicUser($topic, $membership->getMember())?->getLevel()) {
                    $add($membership->getMember(), CommunityNotificationType::Posted);
                }
            }
        }

        foreach ($recipients as [$member, $type]) {
            if (null !== $author && $member->getId() === $author->getId()) {
                continue;
            }
            $this->notify($member, $type, $post, $author);
        }
    }

    public function liked(CommunityPost $post, CommunityMember $actor): void
    {
        $author = $post->getAuthor();
        if (null === $author || $author->getId() === $actor->getId()
            || null !== $this->em->getRepository(CommunityNotification::class)->findOneBy(['member' => $author, 'post' => $post, 'actor' => $actor, 'type' => CommunityNotificationType::Like])) {
            return;
        }
        $this->notify($author, CommunityNotificationType::Like, $post, $actor);
    }

    public function solution(CommunityPost $post, ?CommunityMember $actor): void
    {
        $author = $post->getAuthor();
        if (null !== $author && $author->getId() !== $actor?->getId()) {
            $this->notify($author, CommunityNotificationType::Solution, $post, $actor);
        }
    }

    public function approved(CommunityPost $post): void
    {
        if (null !== $post->getAuthor()) {
            $this->notify($post->getAuthor(), CommunityNotificationType::Approved, $post, null);
        }
    }

    /**
     * Someone asks to join a group: only a push to its leadership (the requests wait on the group page).
     */
    public function requested(CommunityGroup $group, CommunityMember $member): void
    {
        $slug = $this->settings->forOrganization($group->getOrganization())->getSlug();
        foreach ($this->groups->members($group) as $membership) {
            if ($membership->isOwner() && !$membership->getMember()->isDeleted()) {
                $this->center->push($membership->getMember()->getUser(), PushCategory::Community, new PushMessage(
                    $group->getName(),
                    $this->urls->generate('community_group', ['slug' => $slug, 'id' => $group->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
                    'community-group-'.$group->getId(),
                    $this->translator->trans('community.push.group_request', ['%actor%' => '@'.$member->getUsername()], locale: $membership->getMember()->getLocale() ?? Locales::APP),
                ));
            }
        }
    }

    /**
     * Mentioned user names (lower case) and those of them that appear in quotes.
     *
     * @return array{list<string>, list<string>}
     */
    public static function names(string $body): array
    {
        // code is not a mention
        $text = (string) preg_replace(['/```.*?```/s', '/`[^`\n]*`/'], '', $body);
        $mentioned = [];
        $quoted = [];
        foreach (explode("\n", $text) as $line) {
            if (preg_match_all(self::MENTION, $line, $matches) > 0) {
                foreach ($matches[1] as $name) {
                    $name = mb_strtolower($name);
                    $mentioned[$name] = $name;
                    if (str_starts_with(ltrim($line), '>')) {
                        $quoted[$name] = $name;
                    }
                }
            }
        }

        return [array_values($mentioned), array_values($quoted)];
    }

    private function notify(CommunityMember $member, CommunityNotificationType $type, CommunityPost $post, ?CommunityMember $actor): void
    {
        if ($member->isDeleted()) {
            return;
        }
        $state = $this->em->getRepository(CommunityTopicUser::class)->findOneBy(['topic' => $post->getTopic(), 'member' => $member]);
        if (CommunityWatch::Muted === $state?->getLevel()) {
            return;
        }
        $category = $post->getTopic()->getCategory();
        $group = null;
        if (CommunityAccess::Group === $category->getAccess()) {
            // never to people outside the group (a mention or an old watch must not leak anything)
            $group = $this->groups->findForCategory($category);
            $membership = null === $group ? null : $this->groups->membership($group, $member);
            if (null === $membership || $membership->isPending() || CommunityWatch::Muted === $membership->getLevel()) {
                return;
            }
        }
        // internal categories: never to forum members outside the organization (e.g. after their term ended)
        if (CommunityAccess::Organization === $category->getAccess() && null === $category->getOrganization()->getMembership($member->getUser())) {
            return;
        }
        // members-only categories: the recipient is a member anyway; public ones everyone may read
        $notification = new CommunityNotification($member, $type, $post, $actor);
        $this->em->persist($notification);
        $this->push($notification, $group);
    }

    private function push(CommunityNotification $notification, ?CommunityGroup $group): void
    {
        $post = $notification->getPost();
        $topic = $post->getTopic();
        $actor = $notification->getActor();
        $slug = $this->settings->forOrganization($topic->getOrganization())->getSlug();
        $url = $this->urls->generate('community_topic', ['slug' => $slug, 'id' => $topic->getId(), 'number' => $post->getNumber()], UrlGeneratorInterface::ABSOLUTE_URL).'#post-'.$post->getNumber();
        // in the language the recipient last used in the forum
        $locale = $notification->getMember()->getLocale() ?? Locales::APP;
        $actorName = null === $actor ? $this->translator->trans('community.someone', locale: $locale) : '@'.$actor->getUsername();
        if (null !== $group) {
            $title = $group->getName();
            $body = $this->translator->trans('community.push.group.'.$notification->getType()->value, ['%actor%' => $actorName], locale: $locale);
        } else {
            $title = $topic->getOrganization()->getName();
            $body = $this->translator->trans('community.notification.'.$notification->getType()->value, ['%actor%' => $actorName, '%topic%' => $topic->getTitle()], locale: $locale);
        }
        // one message per topic on the device: new posts replace the previous one
        $this->center->push($notification->getMember()->getUser(), PushCategory::Community, new PushMessage($title, $url, 'community-topic-'.$topic->getId(), $body));
    }
}
