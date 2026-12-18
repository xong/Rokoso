<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityBookmark;
use App\Entity\CommunityCategory;
use App\Entity\CommunityFlag;
use App\Entity\CommunityLike;
use App\Entity\CommunityMember;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\CommunityTopicUser;
use App\Enum\CommunityAccess;
use App\Enum\CommunityFlagReason;
use App\Enum\CommunityWatch;
use App\Repository\CommunityNotificationRepository;
use App\Repository\CommunityPostRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Everything that changes topics and posts of the public forum, with counters, read state and notifications.
 * Posts of new people (trust level 0) wait for approval; from three reports of different people a post is hidden.
 */
final readonly class CommunityPosting
{
    public const int FLAGS_TO_HIDE = 3;

    public function __construct(
        private EntityManagerInterface $em,
        private CommunityPostRepository $posts,
        private CommunityNotificationRepository $notifications,
        private CommunityNotifier $notifier,
    ) {
    }

    public function createTopic(Viewer $viewer, CommunityTopic $topic, string $body): CommunityPost
    {
        $member = $this->member($viewer);
        $post = (new CommunityPost($topic, $member))->setBody($body);
        $pending = $this->needsReview($viewer, $member, $topic->getCategory());
        $topic->setPending($pending);
        $post->setPending($pending)->setNumber($topic->nextNumber());
        $this->em->persist($topic);
        $this->em->persist($post);
        $this->state($topic, $member)->setLevel(CommunityWatch::Watching)->read($post->getNumber());
        $this->published($post, $pending);

        return $post;
    }

    public function reply(Viewer $viewer, CommunityTopic $topic, string $body, ?int $replyTo): CommunityPost
    {
        $member = $this->member($viewer);
        $pending = $this->needsReview($viewer, $member, $topic->getCategory());
        $post = (new CommunityPost($topic, $member))->setBody($body)->setPending($pending)->setNumber($topic->nextNumber());
        if (null !== $replyTo && null !== $this->posts->findByNumber($topic, $replyTo)) {
            $post->setReplyTo($replyTo);
        }
        $this->em->persist($post);
        $this->state($topic, $member)->raise(CommunityWatch::Tracking)->read($post->getNumber());
        $this->published($post, $pending);

        return $post;
    }

    public function edit(CommunityPost $post, string $body, ?string $title = null): void
    {
        $post->setBody($body)->markEdited();
        if (null !== $title && $post->isFirst()) {
            $post->getTopic()->setTitle($title);
        }
        $this->em->flush();
    }

    /** Review queue: the post appears and its author counts towards trust. */
    public function approve(CommunityPost $post): void
    {
        if (!$post->isPending()) {
            return;
        }
        $post->setPending(false);
        $topic = $post->getTopic();
        if ($post->isFirst()) {
            $topic->setPending(false);
        }
        $post->getAuthor()?->countApprovedPost()->addPostCount(1);
        $this->refresh($topic);
        $this->notifier->approved($post);
        if (!$topic->isPending()) {
            $this->notifier->posted($post);
        }
        $this->em->flush();
    }

    /** Review queue: rejected posts are deleted (a rejected first post takes the topic with it). */
    public function reject(CommunityPost $post): void
    {
        $post->setDeleted(true);
        if ($post->isFirst()) {
            $post->getTopic()->setDeleted(true);
        }
        $this->resolveFlags($post, true);
        $this->refresh($post->getTopic());
        $this->em->flush();
    }

    public function delete(CommunityPost $post): void
    {
        if ($post->isDeleted()) {
            return;
        }
        $post->setDeleted(true);
        if ($post->isFirst()) {
            $post->getTopic()->setDeleted(true);
        }
        if (!$post->isPending()) {
            $post->getAuthor()?->addPostCount(-1);
        }
        if ($post->getTopic()->getSolution() === $post) {
            $post->getTopic()->setSolution(null);
        }
        $this->refresh($post->getTopic());
        $this->em->flush();
    }

    public function restore(CommunityPost $post): void
    {
        if (!$post->isDeleted()) {
            return;
        }
        $post->setDeleted(false);
        if ($post->isFirst()) {
            $post->getTopic()->setDeleted(false);
        }
        if (!$post->isPending()) {
            $post->getAuthor()?->addPostCount(1);
        }
        $this->refresh($post->getTopic());
        $this->em->flush();
    }

    public function deleteTopic(CommunityTopic $topic, bool $deleted): void
    {
        $topic->setDeleted($deleted);
        $this->refreshCategory($topic->getCategory());
        $this->em->flush();
    }

    public function move(CommunityTopic $topic, CommunityCategory $category): void
    {
        $old = $topic->getCategory();
        $topic->setCategory($category);
        if (!$category->hasSolutions()) {
            $topic->setSolution(null);
        }
        $this->em->flush();
        $this->refreshCategory($old);
        $this->refreshCategory($category);
        $this->em->flush();
    }

    /** @return bool liked afterwards */
    public function toggleLike(CommunityPost $post, CommunityMember $member): bool
    {
        $like = $this->posts->findLike($post, $member);
        $delta = null === $like ? 1 : -1;
        if (null === $like) {
            $this->em->persist(new CommunityLike($post, $member));
            $this->notifier->liked($post, $member);
        } else {
            $this->em->remove($like);
        }
        $post->addLikeCount($delta);
        $post->getTopic()->addLikeCount($delta);
        $post->getAuthor()?->addLikesReceived($delta);
        $this->em->flush();

        return 1 === $delta;
    }

    /** @return bool bookmarked afterwards */
    public function toggleBookmark(CommunityPost $post, CommunityMember $member): bool
    {
        $bookmark = $this->posts->findBookmark($post, $member);
        if (null === $bookmark) {
            $this->em->persist(new CommunityBookmark($post, $member));
        } else {
            $this->em->remove($bookmark);
        }
        $this->em->flush();

        return null === $bookmark;
    }

    /**
     * Report of a post; a moderator's report hides it at once, otherwise three reports do.
     *
     * @return bool false if this person already reported the post
     */
    public function flag(CommunityPost $post, CommunityMember $member, CommunityFlagReason $reason, ?string $message, bool $moderator): bool
    {
        if (null !== $this->posts->findFlag($post, $member)) {
            return false;
        }
        $this->em->persist((new CommunityFlag($post, $member, $reason))->setMessage($message));
        $this->em->flush();
        if ($moderator || \count($this->posts->openFlags($post)) >= self::FLAGS_TO_HIDE) {
            $post->setHidden(true);
            $this->em->flush();
        }

        return true;
    }

    /**
     * Moderation decision on the reports: agreed = the post stays hidden, otherwise it is shown again.
     */
    public function resolveFlags(CommunityPost $post, bool $agreed): void
    {
        foreach ($this->posts->openFlags($post) as $flag) {
            $flag->resolve($agreed);
        }
        $post->setHidden($agreed);
        $this->em->flush();
    }

    public function setHidden(CommunityPost $post, bool $hidden): void
    {
        $post->setHidden($hidden);
        $this->em->flush();
    }

    public function markSolution(CommunityTopic $topic, ?CommunityPost $post, ?CommunityMember $actor): void
    {
        $topic->setSolution($post);
        if (null !== $post) {
            $this->notifier->solution($post, $actor);
        }
        $this->em->flush();
    }

    /**
     * Remembers how far the member read and marks notifications of these posts as read.
     * Opened topics are tracked from then on (unread count in the lists, like Discourse).
     */
    public function read(CommunityTopic $topic, CommunityMember $member, int $number): void
    {
        $this->state($topic, $member)->raise(CommunityWatch::Tracking)->read($number);
        $this->notifications->markReadUpTo($member, (int) $topic->getId(), $number);
        $this->em->flush();
    }

    public function watch(CommunityTopic $topic, CommunityMember $member, CommunityWatch $level): void
    {
        $this->state($topic, $member)->setLevel($level);
        $this->em->flush();
    }

    public function state(CommunityTopic $topic, CommunityMember $member): CommunityTopicUser
    {
        $state = null === $topic->getId() ? null : $this->em->getRepository(CommunityTopicUser::class)->findOneBy(['topic' => $topic, 'member' => $member]);
        if (null === $state) {
            foreach ($this->em->getUnitOfWork()->getScheduledEntityInsertions() as $scheduled) {
                if ($scheduled instanceof CommunityTopicUser && $scheduled->getTopic() === $topic && $scheduled->getMember() === $member) {
                    return $scheduled;
                }
            }
            $state = new CommunityTopicUser($topic, $member);
            $this->em->persist($state);
        }

        return $state;
    }

    /** Recounts the topic (visible posts, last post, highest number) and its category. */
    public function refresh(CommunityTopic $topic): void
    {
        $this->em->flush();
        $last = $this->posts->highestVisible($topic);
        $topic->setPostCount($this->posts->countVisible($topic))
            ->setHighestNumber($last?->getNumber() ?? 0);
        if (null !== $last) {
            $topic->setLastPost($last->getCreatedAt(), $last->getAuthor());
        }
        $this->refreshCategory($topic->getCategory());
    }

    public function refreshCategory(CommunityCategory $category): void
    {
        $this->em->flush();
        $category->setTopicCount((int) $this->em->createQuery(
            'SELECT COUNT(t.id) FROM App\Entity\CommunityTopic t WHERE t.category = :category AND t.deletedAt IS NULL AND t.pending = false',
        )->setParameter('category', $category)->getSingleScalarResult());
    }

    private function published(CommunityPost $post, bool $pending): void
    {
        $this->em->flush();
        if (!$pending) {
            $post->getAuthor()?->addPostCount(1);
            $this->refresh($post->getTopic());
            $this->notifier->posted($post);
        }
        $this->em->flush();
    }

    /**
     * First posts of new people wait for the moderation; not in closed groups, whose members were invited
     * or confirmed (and the forum moderation does not read there).
     */
    private function needsReview(Viewer $viewer, CommunityMember $member, CommunityCategory $category): bool
    {
        return !$member->isTrusted() && !$viewer->moderates($category) && CommunityAccess::Group !== $category->getAccess();
    }

    private function member(Viewer $viewer): CommunityMember
    {
        return $viewer->member ?? throw new \LogicException('Writing needs a forum profile.');
    }
}
