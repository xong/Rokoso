<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\Acknowledgement;
use App\Entity\CalendarItem;
use App\Entity\CommunityBookmark;
use App\Entity\CommunityCategory;
use App\Entity\CommunityMember;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\CommunityTopicUser;
use App\Entity\ForumBoard;
use App\Entity\ForumPost;
use App\Entity\ForumTopic;
use App\Entity\ForumTopicRead;
use App\Entity\Organization;
use App\Entity\Poll;
use App\Entity\ShelfItem;
use App\Entity\User;
use App\Entity\Watch;
use App\Enum\CommunityAccess;
use App\Enum\CommunityWatch;
use App\Locale\Locales;
use App\Repository\CommunityCategoryRepository;
use App\Repository\CommunityMemberRepository;
use App\Repository\PublicSettingsRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Takes the internal forum of an organization over into the forum of its public page (Entscheidung 113):
 * every area becomes a category only members of the organization read ({@see CommunityAccess::Organization}),
 * topics and posts keep author, times and order, every full member gets a forum profile. The old data stays
 * (attachments and inline images keep working through their old links), old addresses redirect. Polls, tasks,
 * projects, watching and "Gemerkt" move along ({@see relink()}).
 */
final readonly class InternalForumMerger
{
    public function __construct(
        private EntityManagerInterface $em,
        private PublicSettingsRepository $publicSettings,
        private CommunityMemberRepository $members,
        private CommunityCategoryRepository $categories,
        private CommunityContext $context,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Why the organization cannot be merged (translation key), or null.
     */
    public function blocker(Organization $organization): ?string
    {
        return match (true) {
            null !== $organization->getForumMergedAt() => 'forum.merge.blocked_done',
            null === $this->publicSettings->forOrganization($organization)->getSlug() => 'forum.merge.blocked_slug',
            default => null,
        };
    }

    /**
     * What a merge would create, without writing anything.
     *
     * @return array{categories: int, topics: int, posts: int, profiles: int}
     */
    public function preview(Organization $organization): array
    {
        $boards = $this->em->getRepository(ForumBoard::class)->findBy(['organization' => $organization]);
        $count = fn (string $dql): int => [] === $boards ? 0 : (int) $this->em->createQuery($dql)->setParameter('boards', $boards)->getSingleScalarResult();

        return [
            // without areas there is still one internal category ({@see merge()})
            'categories' => max(1, \count($boards)),
            'topics' => $count('SELECT COUNT(t.id) FROM '.ForumTopic::class.' t WHERE t.board IN (:boards)'),
            'posts' => $count('SELECT COUNT(p.id) FROM '.ForumPost::class.' p JOIN p.topic t WHERE t.board IN (:boards)'),
            'profiles' => \count(array_filter($organization->getMembers(), fn (User $u): bool => null === $this->members->findForUser($organization, $u))),
        ];
    }

    /**
     * @return array{categories: int, topics: int, posts: int, profiles: int}
     */
    public function merge(Organization $organization, bool $dryRun = false): array
    {
        if (null !== $blocker = $this->blocker($organization)) {
            throw new \RuntimeException($blocker);
        }
        $settings = $this->publicSettings->forOrganization($organization);
        $result = ['categories' => 0, 'topics' => 0, 'posts' => 0, 'profiles' => 0];
        $this->em->beginTransaction();
        try {
            /** @var array<int, CommunityMember> $profiles by user id */
            $profiles = [];
            $profile = function (?User $user) use ($organization, $settings, &$profiles, &$result): ?CommunityMember {
                if (null === $user || null === $user->getId() || null !== $user->getDeletedAt()) {
                    return null;
                }
                if (!isset($profiles[$user->getId()])) {
                    $member = $this->members->findForUser($organization, $user);
                    if (null === $member) {
                        $member = $this->context->join($settings, $user, $this->username($organization, $user), null);
                        $this->em->flush();
                        ++$result['profiles'];
                    }
                    $profiles[$user->getId()] = $member;
                }

                return $profiles[$user->getId()];
            };
            // everybody in the organization can take part right away
            foreach ($organization->getMembers() as $user) {
                $profile($user);
            }

            $position = 100;
            foreach ($this->boards($organization) as $board) {
                $names = array_map(static fn (ForumBoard $b): string => $b->getName(), $board->getPath());
                $category = (new CommunityCategory($organization))
                    ->setName(mb_substr(implode(' – ', $names), 0, 80))
                    ->setSlug($this->slug($organization, implode('-', $names)))
                    ->setDescription($board->getDescription())
                    ->setAccess(CommunityAccess::Organization)
                    ->setPosition($position++)
                    ->setLegacyBoardId($board->getId());
                $this->em->persist($category);
                $this->em->flush();
                ++$result['categories'];

                $topics = $this->em->getRepository(ForumTopic::class)->findBy(['board' => $board], ['createdAt' => 'ASC']);
                foreach ($topics as $old) {
                    $topic = (new CommunityTopic($category, $profile($old->getCreatedBy())))
                        ->setTitle($old->getTitle())
                        ->importFrom((int) $old->getId(), $old->getCreatedAt());
                    $this->em->persist($topic);
                    $last = null;
                    $count = 0;
                    foreach ($old->getPosts() as $oldPost) {
                        $author = $profile($oldPost->getAuthor());
                        $post = (new CommunityPost($topic, $author))
                            ->setBody($this->body($oldPost))
                            ->setNumber($topic->nextNumber())
                            ->importFrom($oldPost->getCreatedAt(), $oldPost->getEditedAt());
                        $this->em->persist($post);
                        $author?->addPostCount(1);
                        $last = $post;
                        ++$count;
                    }
                    $topic->setPostCount($count)->setHighestNumber($last?->getNumber() ?? 0);
                    if (null !== $last) {
                        $topic->setLastPost($last->getCreatedAt(), $last->getAuthor());
                    }
                    $this->em->flush();
                    // who had read everything stays without "unread"
                    foreach ($this->em->getRepository(ForumTopicRead::class)->findBy(['topic' => $old]) as $read) {
                        $reader = $profile($read->getUser());
                        if (null !== $reader && null !== $last && $read->getReadAt() >= $old->getLastPostAt()) {
                            $state = new CommunityTopicUser($topic, $reader);
                            $state->read($last->getNumber());
                            $this->em->persist($state);
                        }
                    }
                    ++$result['topics'];
                    $result['posts'] += $count;
                }
                $category->setTopicCount(\count($topics));
                $this->em->flush();
            }
            // an internal forum without areas still needs a place for internal topics
            if (0 === $result['categories']) {
                $this->em->persist($this->internalCategory($organization, $position));
                ++$result['categories'];
            }
            $this->relink($organization);
            $organization->setForumMergedAt(new \DateTimeImmutable());
            $this->em->flush();
            if ($dryRun) {
                $this->em->rollback();
                $this->em->clear();
            } else {
                $this->em->commit();
            }
        } catch (\Throwable $e) {
            $this->em->rollback();
            throw $e;
        }

        return $result;
    }

    /**
     * Moves what pointed at topics of the internal forum to the topics they were taken over to: polls, tasks and the
     * project (topic, else its area), watching (→ notifications for every reply) and "Gemerkt" (→ bookmark of the first
     * post). Safe to run again, also for organizations merged before this existed.
     *
     * @return int links moved
     */
    public function relink(Organization $organization): int
    {
        /** @var list<CommunityTopic> $topics */
        $topics = $this->em->createQuery('SELECT t FROM '.CommunityTopic::class.' t JOIN t.category c WHERE c.organization = :organization AND t.legacyTopicId IS NOT NULL')
            ->setParameter('organization', $organization)->getResult();
        $moved = 0;
        foreach ($topics as $topic) {
            $old = $this->em->find(ForumTopic::class, (int) $topic->getLegacyTopicId());
            if (null === $old) {
                continue;
            }
            $topic->setProject($topic->getProject() ?? $old->getProject() ?? $old->getBoard()->getProject());
            foreach ($this->em->getRepository(Poll::class)->findBy(['topic' => $old, 'communityTopic' => null]) as $poll) {
                $poll->setCommunityTopic($topic);
                ++$moved;
            }
            // "zur Kenntnis nehmen": request and confirmations move along
            if ($old->isAcknowledgeRequired()) {
                $topic->setAcknowledgeRequired(true);
            }
            foreach ($this->em->getRepository(Acknowledgement::class)->findBy(['forumTopic' => $old]) as $acknowledgement) {
                if (null === $this->em->getRepository(Acknowledgement::class)->findOneBy(['user' => $acknowledgement->getUser(), 'communityTopic' => $topic])) {
                    $this->em->persist(new Acknowledgement($acknowledgement->getUser(), $topic));
                    ++$moved;
                }
            }
            foreach ($this->em->getRepository(CalendarItem::class)->findBy(['sourceTopic' => $old, 'sourceCommunityTopic' => null]) as $task) {
                $task->setSourceCommunityTopic($topic);
                ++$moved;
            }
            foreach ($this->em->getRepository(Watch::class)->findBy(['topic' => $old]) as $watch) {
                $member = $this->members->findForUser($organization, $watch->getUser());
                if (null !== $member) {
                    $state = $this->em->getRepository(CommunityTopicUser::class)->findOneBy(['topic' => $topic, 'member' => $member]);
                    if (null === $state) {
                        $state = new CommunityTopicUser($topic, $member);
                        $this->em->persist($state);
                    }
                    $state->raise(CommunityWatch::Watching);
                    ++$moved;
                }
                $this->em->remove($watch);
            }
            $first = $this->em->getRepository(CommunityPost::class)->findOneBy(['topic' => $topic, 'number' => 1]);
            foreach ($this->em->getRepository(ShelfItem::class)->findBy(['topic' => $old]) as $item) {
                $member = $this->members->findForUser($organization, $item->getOwner());
                if (null !== $member && null !== $first && null === $this->em->getRepository(CommunityBookmark::class)->findOneBy(['post' => $first, 'member' => $member])) {
                    $this->em->persist(new CommunityBookmark($first, $member));
                    ++$moved;
                }
                $this->em->remove($item);
            }
        }
        $this->em->flush();

        return $moved;
    }

    /**
     * Areas parents first, so the categories keep the order of the tree.
     *
     * @return list<ForumBoard>
     */
    private function boards(Organization $organization): array
    {
        $boards = $this->em->getRepository(ForumBoard::class)->findBy(['organization' => $organization]);
        usort($boards, static fn (ForumBoard $a, ForumBoard $b): int => array_map(static fn (ForumBoard $x): string => mb_strtolower($x->getName()), $a->getPath())
            <=> array_map(static fn (ForumBoard $x): string => mb_strtolower($x->getName()), $b->getPath()));

        return $boards;
    }

    /** The text with links to attachments that the text does not show yet (old links keep working). */
    private function body(ForumPost $post): string
    {
        $body = $post->getBody();
        $links = [];
        foreach ($post->getAttachments() as $upload) {
            $url = $this->urls->generate('forum_upload', ['id' => $upload->getId()]);
            if (!str_contains($body, $url)) {
                $links[] = \sprintf('- [%s](%s)', str_replace(['[', ']'], '', $upload->getFilename()), $url);
            }
        }

        return [] === $links ? $body : rtrim($body)."\n\n".implode("\n", $links);
    }

    private function username(Organization $organization, User $user): string
    {
        $base = CommunityMember::suggestUsername($user->getName() ?: (strstr($user->getEmail(), '@', true) ?: 'mitglied'));
        $username = $base;
        for ($i = 2; !$this->context->isUsernameFree($organization, $username) && $i < 1000; ++$i) {
            $username = mb_substr($base, 0, 17).$i;
        }

        return $username;
    }

    private function internalCategory(Organization $organization, int $position): CommunityCategory
    {
        $name = $this->translator->trans('community.category.internal_name', locale: Locales::APP);

        return (new CommunityCategory($organization))
            ->setName($name)
            ->setSlug($this->slug($organization, $name))
            ->setDescription($this->translator->trans('community.category.internal_description', locale: Locales::APP))
            ->setAccess(CommunityAccess::Organization)
            ->setPosition($position);
    }

    private function slug(Organization $organization, string $name): string
    {
        $base = mb_substr(CommunityCategory::slugify($name), 0, 50) ?: 'intern';
        $slug = $base;
        for ($i = 2; null !== $this->categories->findOneBy(['organization' => $organization, 'slug' => $slug]); ++$i) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
