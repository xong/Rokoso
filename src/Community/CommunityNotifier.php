<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityMember;
use App\Entity\CommunityNotification;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopicUser;
use App\Enum\CommunityNotificationType;
use App\Enum\CommunityWatch;
use App\Repository\CommunityMemberRepository;
use App\Repository\CommunityPostRepository;
use App\Repository\CommunityTopicRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Who in the public forum is notified about what (one notification per person and post, the most specific one wins:
 * mention, quote, answer, then "new post" for people watching the topic). Emails go out later via app:notify.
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
    ) {
    }

    /**
     * A post became visible (written by a trusted person or approved).
     */
    public function posted(CommunityPost $post): void
    {
        $topic = $post->getTopic();
        $author = $post->getAuthor();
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
        // members-only categories: the recipient is a member anyway; public ones everyone may read
        $this->em->persist(new CommunityNotification($member, $type, $post, $actor));
    }
}
