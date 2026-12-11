<?php

declare(strict_types=1);

namespace App\Controller;

use App\Community\Viewer;
use App\Entity\CommunityCategory;
use App\Entity\CommunityNotification;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Enum\CommunityWatch;
use App\Form\Community\FlagType;
use App\Form\Community\PostEditType;
use App\Form\Community\ReplyType;
use App\Form\Community\TopicType;
use App\Repository\CommunityMemberRepository;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public forum of an organization (like Discourse): topic lists, categories, topics with answers,
 * likes, bookmarks, solutions, reports, profiles, search and notifications.
 */
#[Route('/p/{slug<[a-z0-9-]+>}/forum')]
final class CommunityController extends AbstractCommunityController
{
    /** URL segment => list */
    public const array LISTS = ['neueste' => 'latest', 'neu' => 'new', 'ungelesen' => 'unread', 'top' => 'top'];
    /** Periods of "Top" (URL value => start) */
    public const array PERIODS = ['woche' => '-1 week', 'monat' => '-1 month', 'jahr' => '-1 year', 'alle' => null];

    #[Route('', name: 'community_index', methods: ['GET'])]
    #[Route('/{list<neu|ungelesen|top|kategorien>}', name: 'community_list', methods: ['GET'])]
    public function index(Request $request, string $slug, string $list = 'neueste'): Response
    {
        $viewer = $this->context->viewer($slug);
        if ('kategorien' === $list) {
            return $this->categoryOverview($viewer);
        }

        return $this->topicList($request, $viewer, null, $list);
    }

    #[Route('/c/{category<[a-z0-9-]+>}/{list<neueste|neu|ungelesen|top>?neueste}', name: 'community_category', methods: ['GET'])]
    public function category(Request $request, string $slug, string $category, string $list): Response
    {
        $viewer = $this->context->viewer($slug);

        return $this->topicList($request, $viewer, $this->findCategory($viewer, $category), $list);
    }

    #[Route('/t/{id<\d+>}/{number<\d+>?}', name: 'community_topic', methods: ['GET'])]
    public function topic(Request $request, string $slug, int $id, ?int $number, CommunityMemberRepository $members, CacheItemPoolInterface $cache): Response
    {
        $viewer = $this->context->viewer($slug);
        $topic = $this->findTopic($viewer, $id);
        $this->countView($request, $topic, $cache);
        $page = null !== $number ? $this->posts->pageOf($viewer, $topic, $number) : $request->query->getInt('seite', 1);

        return $this->showTopic($request, $viewer, $topic, $page, $members);
    }

    #[Route('/t/{id<\d+>}/antworten', name: 'community_reply', methods: ['POST'])]
    public function reply(Request $request, string $slug, int $id, CommunityMemberRepository $members): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $topic = $this->findTopic($viewer, $id);
        if (!$viewer->canReply($topic)) {
            throw $this->createAccessDeniedException();
        }
        $form = $this->replyForm($viewer, $topic, $members);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $replyTo = $form->get('replyTo')->getData();
            $post = $this->posting->reply($viewer, $topic, (string) $form->get('body')->getData(), is_numeric($replyTo) ? (int) $replyTo : null);
            if ($post->isPending()) {
                $this->addFlash('info', 'community.flash.pending');
            }

            return $this->redirect($this->postUrl($viewer, $post));
        }

        $last = (int) ceil(max(1, $this->posts->countInTopic($viewer, $topic)) / \App\Repository\CommunityPostRepository::PER_PAGE);

        return $this->showTopic($request, $viewer, $topic, $last, $members, $form);
    }

    #[Route('/thema/neu', name: 'community_new_topic', methods: ['GET', 'POST'])]
    public function newTopic(Request $request, string $slug, CommunityMemberRepository $members): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        if (!$viewer->canParticipate()) {
            throw $this->createAccessDeniedException();
        }
        $categories = array_values(array_filter($this->categories->findReadable($viewer), $viewer->canCreateTopic(...)));
        if ([] === $categories) {
            return $this->forum($viewer, 'community/message.html.twig', ['title' => 'community.new_topic', 'text' => 'community.no_category']);
        }
        $preselected = null;
        foreach ($categories as $category) {
            if ($category->getSlug() === $request->query->getString('kategorie')) {
                $preselected = $category;
            }
        }
        $form = $this->createForm(TopicType::class, ['category' => $preselected ?? (1 === \count($categories) ? $categories[0] : null)], [
            'categories' => $categories,
            'mentions' => $members->mentionNames($viewer->getOrganization(), null),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var CommunityCategory $category */
            $category = $form->get('category')->getData();
            $topic = (new CommunityTopic($category, $viewer->member))->setTitle((string) $form->get('title')->getData());
            $post = $this->posting->createTopic($viewer, $topic, (string) $form->get('body')->getData());
            if ($post->isPending()) {
                $this->addFlash('info', 'community.flash.pending');
            }

            return $this->redirectToRoute('community_topic', ['slug' => $slug, 'id' => $topic->getId()]);
        }

        return $this->forum($viewer, 'community/topic_form.html.twig', ['form' => $form], $this->status($form));
    }

    #[Route('/beitrag/{id<\d+>}/bearbeiten', name: 'community_post_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, string $slug, int $id, CommunityMemberRepository $members): Response
    {
        $viewer = $this->context->viewer($slug);
        $post = $this->findPost($viewer, $id);
        if (!$viewer->canEdit($post)) {
            throw $this->createAccessDeniedException();
        }
        $form = $this->createForm(PostEditType::class, ['body' => $post->getBody(), 'title' => $post->getTopic()->getTitle()], [
            'with_title' => $post->isFirst(),
            'mentions' => $members->mentionNames($viewer->getOrganization(), $post->getTopic()),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->posting->edit($post, (string) $form->get('body')->getData(), $post->isFirst() ? (string) $form->get('title')->getData() : null);

            return $this->redirect($this->postUrl($viewer, $post));
        }

        return $this->forum($viewer, 'community/post_form.html.twig', ['form' => $form, 'post' => $post], $this->status($form));
    }

    #[Route('/beitrag/{id<\d+>}/{action<like|bookmark|delete|restore|solution|unsolve|approve|reject|hide|unhide|agree|disagree>}', name: 'community_post_action', methods: ['POST'])]
    public function postAction(Request $request, string $slug, int $id, string $action): Response
    {
        $viewer = $this->context->viewer($slug);
        // administrators moderate without a forum profile of their own
        $personal = 'like' === $action || 'bookmark' === $action;
        if (($personal || !$viewer->moderator) && null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $this->checkToken($request, 'community');
        $post = $this->findPost($viewer, $id);
        $topic = $post->getTopic();
        $member = $viewer->member;
        $own = $viewer->isAuthor($post->getAuthor());

        switch ($action) {
            case 'like':
                \assert(null !== $member);
                $this->allow($viewer->canParticipate() && !$own && !$post->isPending() && !$post->isDeleted());
                $this->posting->toggleLike($post, $member);
                break;
            case 'bookmark':
                \assert(null !== $member);
                $this->posting->toggleBookmark($post, $member);
                break;
            case 'delete':
                $this->allow($viewer->moderator || ($own && $viewer->canEdit($post)));
                $this->posting->delete($post);
                $this->addFlash('success', $post->isFirst() ? 'community.flash.topic_deleted' : 'community.flash.post_deleted');
                if ($post->isFirst() && !$viewer->moderator) {
                    return $this->redirectToRoute('community_index', ['slug' => $slug]);
                }
                break;
            case 'restore':
                $this->denyUnlessModerator($viewer);
                $this->posting->restore($post);
                break;
            case 'solution':
            case 'unsolve':
                $this->allow($viewer->canMarkSolution($topic) && !$post->isFirst() && $post->isVisible());
                $this->posting->markSolution($topic, 'solution' === $action ? $post : null, $member);
                break;
            case 'approve':
                $this->denyUnlessModerator($viewer);
                $this->posting->approve($post);
                break;
            case 'reject':
                $this->denyUnlessModerator($viewer);
                $this->posting->reject($post);
                break;
            case 'hide':
            case 'unhide':
                $this->denyUnlessModerator($viewer);
                $this->posting->setHidden($post, 'hide' === $action);
                break;
            default:
                $this->denyUnlessModerator($viewer);
                $this->posting->resolveFlags($post, 'agree' === $action);
        }

        return $this->back($request, $this->postUrl($viewer, $post));
    }

    #[Route('/beitrag/{id<\d+>}/melden', name: 'community_flag', methods: ['GET', 'POST'])]
    public function flag(Request $request, string $slug, int $id): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $post = $this->findPost($viewer, $id);
        $this->allow($viewer->canParticipate() && !$viewer->isAuthor($post->getAuthor()));
        $member = $viewer->member;
        \assert(null !== $member);
        $form = $this->createForm(FlagType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $new = $this->posting->flag($post, $member, $form->get('reason')->getData(), $form->get('message')->getData(), $viewer->moderator);
            $this->addFlash($new ? 'success' : 'info', $new ? 'community.flash.flagged' : 'community.flash.already_flagged');

            return $this->redirect($this->postUrl($viewer, $post));
        }

        return $this->forum($viewer, 'community/flag.html.twig', ['form' => $form, 'post' => $post], $this->status($form));
    }

    #[Route('/t/{id<\d+>}/{action<pin|unpin|close|open|delete|restore|move|watch>}', name: 'community_topic_action', methods: ['POST'])]
    public function topicAction(Request $request, string $slug, int $id, string $action): Response
    {
        $viewer = $this->context->viewer($slug);
        if (('watch' === $action || !$viewer->moderator) && null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $this->checkToken($request, 'community');
        $topic = $this->findTopic($viewer, $id);
        $url = $this->generateUrl('community_topic', ['slug' => $slug, 'id' => $topic->getId()]);
        if ('watch' === $action) {
            $member = $viewer->member;
            \assert(null !== $member);
            $level = CommunityWatch::tryFrom($request->getPayload()->getString('level')) ?? throw $this->createNotFoundException();
            $this->posting->watch($topic, $member, $level);

            return $this->back($request, $url);
        }
        $this->denyUnlessModerator($viewer);
        match ($action) {
            'pin', 'unpin' => $topic->setPinned('pin' === $action),
            'close', 'open' => $topic->setClosed('close' === $action),
            default => null,
        };
        if ('delete' === $action || 'restore' === $action) {
            $this->posting->deleteTopic($topic, 'delete' === $action);
            $this->addFlash('success', 'delete' === $action ? 'community.flash.topic_deleted' : 'community.flash.topic_restored');
        } elseif ('move' === $action) {
            $category = $this->categories->find($request->getPayload()->getInt('category'));
            if (null === $category || $category->getOrganization() !== $viewer->getOrganization()) {
                throw $this->createNotFoundException();
            }
            $this->posting->move($topic, $category);
            $this->addFlash('success', 'community.flash.topic_moved');
        }
        $this->em->flush();

        return $this->back($request, $url);
    }

    #[Route('/u/{username}', name: 'community_user', methods: ['GET'])]
    public function user(Request $request, string $slug, string $username, CommunityMemberRepository $members): Response
    {
        $viewer = $this->context->viewer($slug);
        $member = $members->findByUsername($viewer->getOrganization(), $username);
        if (null === $member || $member->isDeleted()) {
            throw $this->createNotFoundException();
        }
        $tab = 'themen' === $request->query->getString('tab') ? 'topics' : 'posts';

        return $this->forum($viewer, 'community/user.html.twig', [
            'member' => $member,
            'tab' => $tab,
            'posts' => 'posts' === $tab ? $this->posts->byAuthor($viewer, $member) : [],
            'topic_list' => 'topics' === $tab ? $this->topics->byAuthor($viewer, $member) : [],
        ]);
    }

    #[Route('/suche', name: 'community_search', methods: ['GET'])]
    public function search(Request $request, string $slug): Response
    {
        $viewer = $this->context->viewer($slug);
        $query = trim($request->query->getString('q'));

        return $this->forum($viewer, 'community/search.html.twig', [
            'query' => $query,
            'results' => '' === $query ? [] : $this->posts->search($viewer, $query),
        ]);
    }

    #[Route('/benachrichtigungen', name: 'community_notifications', methods: ['GET'])]
    public function notifications(Request $request, string $slug): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        \assert(null !== $viewer->member);
        $items = array_values(array_filter($this->notifications->forMember($viewer->member), static fn (CommunityNotification $n): bool => $viewer->canSeePost($n->getPost())));

        return $this->forum($viewer, 'community/notifications.html.twig', ['items' => $items]);
    }

    #[Route('/benachrichtigungen/gelesen', name: 'community_notifications_read', methods: ['POST'])]
    public function notificationsRead(Request $request, string $slug): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $this->checkToken($request, 'community');
        \assert(null !== $viewer->member);
        $this->notifications->markAllRead($viewer->member);

        return $this->redirectToRoute('community_notifications', ['slug' => $slug]);
    }

    #[Route('/lesezeichen', name: 'community_bookmarks', methods: ['GET'])]
    public function bookmarks(Request $request, string $slug): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        \assert(null !== $viewer->member);

        return $this->forum($viewer, 'community/bookmarks.html.twig', ['bookmarks' => $this->posts->bookmarks($viewer, $viewer->member)]);
    }

    private function topicList(Request $request, Viewer $viewer, ?CommunityCategory $category, string $list): Response
    {
        $kind = self::LISTS[$list] ?? 'latest';
        $page = max(1, $request->query->getInt('seite', 1));
        $period = $request->query->getString('zeitraum');
        $period = \array_key_exists($period, self::PERIODS) ? $period : 'jahr';
        $topics = match ($kind) {
            'new' => null === $viewer->member ? null : $this->topics->new($viewer, $category, $page),
            'unread' => null === $viewer->member ? null : $this->topics->unread($viewer, $category, $page),
            'top' => $this->topics->top($viewer, $category, null === self::PERIODS[$period] ? null : new \DateTimeImmutable(self::PERIODS[$period]), $page),
            default => $this->topics->latest($viewer, $category, $page),
        };

        return $this->forum($viewer, 'community/index.html.twig', [
            'category' => $category,
            'list' => $list,
            'kind' => $kind,
            'period' => $period,
            'topics' => $topics,
            'page' => $page,
            'pages' => null === $topics ? 1 : max(1, (int) ceil(\count($topics) / \App\Repository\CommunityTopicRepository::PER_PAGE)),
            'states' => null === $topics ? [] : $this->topics->topicUsers($viewer->member, $topics),
        ]);
    }

    private function categoryOverview(Viewer $viewer): Response
    {
        $latest = [];
        foreach ($this->categories->findReadable($viewer) as $category) {
            $latest[(int) $category->getId()] = \array_slice(iterator_to_array($this->topics->latest($viewer, $category, 1)), 0, 3);
        }

        return $this->forum($viewer, 'community/categories.html.twig', ['latest' => $latest, 'list' => 'kategorien']);
    }

    /**
     * @param FormInterface<mixed>|null $form reply form with errors
     */
    private function showTopic(Request $request, Viewer $viewer, CommunityTopic $topic, int $page, CommunityMemberRepository $members, ?FormInterface $form = null): Response
    {
        $total = $this->posts->countInTopic($viewer, $topic);
        $pages = max(1, (int) ceil($total / \App\Repository\CommunityPostRepository::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $list = $this->posts->page($viewer, $topic, $page);

        $member = $viewer->member;
        $state = null;
        if (null !== $member) {
            $read = 0;
            foreach ($list as $post) {
                if ($post->isVisible()) {
                    $read = max($read, $post->getNumber());
                }
            }
            $this->posting->read($topic, $member, $read);
            $state = $this->topics->topicUser($topic, $member);
        }

        // "in reply to": authors of answered posts that are on other pages
        $byNumber = [];
        foreach ($list as $post) {
            $byNumber[$post->getNumber()] = $post;
        }
        $missing = array_values(array_diff(array_filter(array_map(static fn (CommunityPost $p): ?int => $p->getReplyTo(), $list)), array_keys($byNumber)));
        if ([] !== $missing) {
            foreach ($this->posts->findBy(['topic' => $topic, 'number' => $missing]) as $post) {
                $byNumber[$post->getNumber()] = $post;
            }
        }

        if (null === $form && $viewer->canReply($topic)) {
            $form = $this->replyForm($viewer, $topic, $members, $this->prefill($request, $viewer, $topic));
        }

        return $this->forum($viewer, 'community/topic.html.twig', [
            'topic' => $topic,
            'posts' => $list,
            'by_number' => $byNumber,
            'page' => $page,
            'pages' => $pages,
            'state' => $state,
            'marks' => $this->posts->marks($member, $list),
            'form' => $form,
            'flag_counts' => $viewer->moderator ? $this->flagCounts($list) : [],
            'move_categories' => $viewer->moderator ? $this->categories->findForOrganization($viewer->getOrganization()) : [],
        ], null !== $form ? $this->status($form) : null);
    }

    /**
     * Answer to or quote of a post without JavaScript (?antwort=N, ?zitat=N).
     *
     * @return array{body?: string, replyTo?: int}
     */
    private function prefill(Request $request, Viewer $viewer, CommunityTopic $topic): array
    {
        $number = $request->query->getInt('zitat') ?: $request->query->getInt('antwort');
        $post = 0 < $number ? $this->posts->findByNumber($topic, $number) : null;
        if (null === $post || !$viewer->canSeePost($post) || !$post->isVisible()) {
            return [];
        }
        $data = ['replyTo' => $post->getNumber()];
        if (0 < $request->query->getInt('zitat')) {
            $data['body'] = $post->quote($this->postUrl($viewer, $post))."\n\n";
        }

        return $data;
    }

    /**
     * @param array{body?: string, replyTo?: int} $data
     *
     * @return FormInterface<mixed>
     */
    private function replyForm(Viewer $viewer, CommunityTopic $topic, CommunityMemberRepository $members, array $data = []): FormInterface
    {
        return $this->createForm(ReplyType::class, $data, [
            'action' => $this->generateUrl('community_reply', ['slug' => $viewer->getSlug(), 'id' => $topic->getId()]),
            'mentions' => $members->mentionNames($viewer->getOrganization(), $topic),
        ]);
    }

    /**
     * @param list<CommunityPost> $posts
     *
     * @return array<int, int> open reports per post id
     */
    private function flagCounts(array $posts): array
    {
        $counts = [];
        foreach ($posts as $post) {
            $open = \count($this->posts->openFlags($post));
            if (0 < $open) {
                $counts[(int) $post->getId()] = $open;
            }
        }

        return $counts;
    }

    /** One view per visitor and hour; only a hash is kept, in the cache. */
    private function countView(Request $request, CommunityTopic $topic, CacheItemPoolInterface $cache): void
    {
        $item = $cache->getItem('community_view_'.hash('sha256', $topic->getId().'|'.$request->getClientIp().'|'.$request->headers->get('user-agent').'|'.date('YmdH')));
        if ($item->isHit()) {
            return;
        }
        $item->set(true)->expiresAfter(3600);
        $cache->save($item);
        $topic->countView();
        $this->em->flush();
    }

    private function allow(bool $allowed): void
    {
        if (!$allowed) {
            throw $this->createAccessDeniedException();
        }
    }
}
