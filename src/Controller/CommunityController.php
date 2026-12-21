<?php

declare(strict_types=1);

namespace App\Controller;

use App\Acknowledgement\Acknowledgements;
use App\Community\CommunityMessages;
use App\Community\Viewer;
use App\Entity\CommunityCategory;
use App\Entity\CommunityNotification;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\CommunityAccess;
use App\Enum\CommunityWatch;
use App\Form\Community\FlagType;
use App\Form\Community\PostEditType;
use App\Form\Community\ReplyType;
use App\Form\Community\TopicType;
use App\Repository\CommunityMemberRepository;
use App\Repository\CommunityPostRepository;
use App\Security\Voter\CommunityTopicVoter;
use App\Twig\CommunityExtension;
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
        $found = $this->findCategory($viewer, $category);

        return $this->topicList($request, $viewer, $found, $list);
    }

    #[Route('/t/{id<\d+>}/{number<\d+>?}', name: 'community_topic', methods: ['GET'])]
    public function topic(Request $request, string $slug, int $id, ?int $number, CommunityMemberRepository $members, CacheItemPoolInterface $cache): Response
    {
        $viewer = $this->context->viewer($slug);
        $topic = $this->findTopic($viewer, $id);
        $this->countView($request, $topic, $cache);
        $page = null !== $number ? $this->posts->pageOf($viewer, $topic, $number) : $request->query->getInt('seite', 1);

        // only what was in view counts as read: the landing post, or the whole page when paging without JavaScript
        return $this->showTopic($request, $viewer, $topic, $page, $members, target: $number, readPage: null === $number && $request->query->has('seite'));
    }

    /**
     * Posts of the endless topic view: ?after=N (next ones), ?before=N (earlier ones), ?near=N (window around N).
     */
    #[Route('/t/{id<\d+>}/beitraege', name: 'community_posts', methods: ['GET'])]
    public function postsFragment(Request $request, string $slug, int $id): Response
    {
        $viewer = $this->context->viewer($slug);
        $topic = $this->findTopic($viewer, $id);
        $query = $request->query;
        if ($query->has('near')) {
            $near = $query->getInt('near');
            $list = [...$this->posts->around($viewer, $topic, $near, false, 5), ...$this->posts->around($viewer, $topic, $near - 1, true)];
        } elseif ($query->has('before')) {
            $list = $this->posts->around($viewer, $topic, $query->getInt('before'), false);
        } else {
            $list = $this->posts->around($viewer, $topic, $query->getInt('after'), true);
        }

        return $this->render('community/_posts.html.twig', $this->postContext($viewer, $topic, $list));
    }

    /**
     * Current stream of a topic (numbers and dates of the visible posts): the topic view asks every now and then
     * and shows "n neue Antworten", like Discourse.
     */
    #[Route('/t/{id<\d+>}/stand', name: 'community_state', methods: ['GET'])]
    public function state(string $slug, int $id): Response
    {
        $viewer = $this->context->viewer($slug);
        $topic = $this->findTopic($viewer, $id);

        $response = $this->json(['stream' => $this->posts->stream($viewer, $topic), 'title' => $topic->getTitle()]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** Answers to a post, expanded below it ("3 Antworten"). */
    #[Route('/t/{id<\d+>}/beitrag/{number<\d+>}/antworten', name: 'community_replies', methods: ['GET'])]
    public function replies(string $slug, int $id, int $number): Response
    {
        $viewer = $this->context->viewer($slug);
        $topic = $this->findTopic($viewer, $id);

        return $this->render('community/_replies.html.twig', [
            'viewer' => $viewer,
            'slug' => $slug,
            'topic' => $topic,
            'replies' => $this->posts->replies($viewer, $topic, $number),
        ]);
    }

    /** Who liked a post (opens below the post when the number is clicked). */
    #[Route('/beitrag/{id<\d+>}/likes', name: 'community_likers', methods: ['GET'])]
    public function likers(string $slug, int $id): Response
    {
        $viewer = $this->context->viewer($slug);
        $post = $this->findPost($viewer, $id);

        return $this->render('community/_likers.html.twig', [
            'slug' => $slug,
            'post' => $post,
            'likers' => $this->posts->likers($post),
        ]);
    }

    /** Reading position of the endless topic view (posts that were in view). */
    #[Route('/t/{id<\d+>}/gelesen', name: 'community_read', methods: ['POST'])]
    public function read(Request $request, string $slug, int $id): Response
    {
        $viewer = $this->context->viewer($slug);
        $member = $viewer->member;
        if (null === $member) {
            return new Response(null, Response::HTTP_NO_CONTENT);
        }
        $this->checkToken($request, 'community');
        $topic = $this->findTopic($viewer, $id);
        $number = min($request->getPayload()->getInt('number'), $topic->getHighestNumber());
        if (0 < $number) {
            $this->posting->read($topic, $member, $number);
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** Preview of the editor: Markdown with linked mentions, like the saved post. */
    #[Route('/vorschau', name: 'community_preview', methods: ['POST'])]
    public function preview(Request $request, string $slug, CommunityExtension $markdown): Response
    {
        $viewer = $this->context->viewer($slug);
        $this->allow($viewer->canParticipate());
        $this->checkToken($request, 'community');
        $body = mb_substr($request->getPayload()->getString('body'), 0, CommunityPost::MAX_LENGTH);

        return new Response($markdown->render($body, $viewer->getOrganization(), $slug));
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
        // the docked editor sends by fetch and wants the number of the new post to jump to it
        $json = \in_array('application/json', $request->getAcceptableContentTypes(), true);
        if ($form->isSubmitted() && $form->isValid()) {
            $replyTo = $form->get('replyTo')->getData();
            $post = $this->posting->reply($viewer, $topic, (string) $form->get('body')->getData(), is_numeric($replyTo) ? (int) $replyTo : null);
            if ($json) {
                return $this->json([
                    'number' => $post->getNumber(),
                    'date' => $post->getCreatedAt()->getTimestamp(),
                    'url' => $this->postUrl($viewer, $post),
                    'message' => $post->isPending() ? $this->translator->trans('community.flash.pending') : null,
                ]);
            }
            if ($post->isPending()) {
                $this->addFlash('info', 'community.flash.pending');
            }

            return $this->redirect($this->postUrl($viewer, $post));
        }
        if ($json) {
            return $this->formErrors($form);
        }

        $last = (int) ceil(max(1, $this->posts->countInTopic($viewer, $topic)) / CommunityPostRepository::PER_PAGE);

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
        // closed groups are rooms of their own: a topic there starts in the group ("Neues Thema" there), never from the list
        // of categories, so nobody mixes up who reads along (Entscheidung 133)
        $group = null;
        foreach ($categories as $category) {
            if (CommunityAccess::Group === $category->getAccess() && $category->getSlug() === $request->query->getString('kategorie')) {
                $group = $category;
            }
        }
        $categories = null !== $group ? [$group] : array_values(array_filter($categories, static fn (CommunityCategory $c): bool => CommunityAccess::Group !== $c->getAccess()));
        if ([] === $categories) {
            return $this->forum($viewer, 'community/message.html.twig', ['title' => 'community.new_topic', 'text' => 'community.no_category']);
        }
        $internal = array_values(array_filter($categories, static fn (CommunityCategory $c): bool => CommunityAccess::Organization === $c->getAccess()));
        // members of the organization mostly write internally: those categories first, so nothing lands in public by accident
        $categories = [...$internal, ...array_filter($categories, static fn (CommunityCategory $c): bool => !\in_array($c, $internal, true))];
        $preselected = null;
        foreach ($categories as $category) {
            if ($category->getSlug() === $request->query->getString('kategorie')) {
                $preselected = $category;
            }
        }
        // "Verfassen → Forenthema" and the project page ask for an internal topic
        if (null === $preselected && $request->query->getBoolean('intern') && 1 === \count($internal)) {
            $preselected = $internal[0];
        }
        $projects = [] !== $internal ? $this->projectsFor($viewer) : [];
        $project = null;
        foreach ($projects as $candidate) {
            if ($candidate->getId() === $request->query->getInt('projekt')) {
                $project = $candidate;
            }
        }
        $form = $this->createForm(TopicType::class, ['category' => $preselected ?? (1 === \count($categories) ? $categories[0] : null), 'project' => $project], [
            'categories' => $categories,
            'mentions' => $members->mentionNames($viewer->getOrganization(), null),
            'projects' => $projects,
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var CommunityCategory $category */
            $category = $form->get('category')->getData();
            $topic = (new CommunityTopic($category, $viewer->member))->setTitle((string) $form->get('title')->getData());
            if ($topic->isInternal() && $form->has('project')) {
                $topic->setProject($form->get('project')->getData());
            }
            $post = $this->posting->createTopic($viewer, $topic, (string) $form->get('body')->getData());
            if ($post->isPending()) {
                $this->addFlash('info', 'community.flash.pending');
            }

            return $this->redirectToRoute('community_topic', ['slug' => $slug, 'id' => $topic->getId()]);
        }

        return $this->forum($viewer, 'community/topic_form.html.twig', ['form' => $form, 'group' => $group], $this->status($form));
    }

    #[Route('/beitrag/{id<\d+>}/bearbeiten', name: 'community_post_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, string $slug, int $id, CommunityMemberRepository $members): Response
    {
        $viewer = $this->context->viewer($slug);
        $post = $this->findPost($viewer, $id);
        if (!$viewer->canEdit($post)) {
            throw $this->createAccessDeniedException();
        }
        $topic = $post->getTopic();
        // the docked editor of the topic view loads and saves by fetch (JSON) and replaces only the post
        $json = \in_array('application/json', $request->getAcceptableContentTypes(), true);
        if ($json && $request->isMethod('GET')) {
            return $this->json(['body' => $post->getBody(), 'title' => $post->isFirst() ? $topic->getTitle() : null, 'number' => $post->getNumber()]);
        }
        $form = $this->createForm(PostEditType::class, ['body' => $post->getBody(), 'title' => $topic->getTitle()], [
            'with_title' => $post->isFirst(),
            'mentions' => $members->mentionNames($viewer->getOrganization(), $topic),
            // fetch sends the token of the forum instead
            'csrf_protection' => !$json,
        ]);
        if ($json && $request->isMethod('POST')) {
            $this->checkToken($request, 'community');
            $payload = $request->getPayload();
            $form->submit(['body' => $payload->getString('body')] + ($post->isFirst() ? ['title' => $payload->getString('title')] : []));
        } else {
            $form->handleRequest($request);
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $this->posting->edit($post, (string) $form->get('body')->getData(), $post->isFirst() ? (string) $form->get('title')->getData() : null);
            if ($json) {
                return $this->json([
                    'number' => $post->getNumber(),
                    'title' => $topic->getTitle(),
                    'html' => $this->renderView('community/_posts.html.twig', $this->postContext($viewer, $topic, [$post])),
                ]);
            }

            return $this->redirect($this->postUrl($viewer, $post));
        }
        if ($json) {
            return $this->formErrors($form);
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
        // the forum moderation decides on reports from closed groups without reading the group
        $post = \in_array($action, ['agree', 'disagree', 'hide', 'unhide'], true) ? $this->reportedGroupPost($viewer, $id) : null;
        $post ??= $this->findPost($viewer, $id);
        $topic = $post->getTopic();
        $member = $viewer->member;
        $own = $viewer->isAuthor($post->getAuthor());
        // the endless topic view sends by fetch and replaces only this post
        $fragment = $request->headers->has('X-Community-Fragment');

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
                $leave = $post->isFirst() && !$viewer->moderator;
                if ($leave || !$fragment) {
                    $this->addFlash('success', $post->isFirst() ? 'community.flash.topic_deleted' : 'community.flash.post_deleted');
                }
                if ($leave) {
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
        if ($fragment) {
            // a solution changes the first post (summary) and the former solution as well: the view reloads them
            $list = $viewer->canSeePost($post) ? [$post] : [];

            return $this->render('community/_posts.html.twig', $this->postContext($viewer, $topic, $list));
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
            // topics never move into or out of a closed group: its members would lose or gain them unnoticed
            $this->allow(CommunityAccess::Group !== $category->getAccess() && CommunityAccess::Group !== $topic->getCategory()->getAccess());
            $this->posting->move($topic, $category);
            $this->addFlash('success', 'community.flash.topic_moved');
        }
        $this->em->flush();

        return $this->back($request, $url);
    }

    #[Route('/u/{username}', name: 'community_user', methods: ['GET'])]
    public function user(Request $request, string $slug, string $username, CommunityMemberRepository $members, CommunityMessages $messages): Response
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
            // button "Nachricht schreiben" only where starting a conversation would work
            'can_message' => null !== $viewer->member && $messages->canWrite($viewer) && null === $messages->refusal($viewer->member, $member),
        ]);
    }

    #[Route('/suche', name: 'community_search', methods: ['GET'])]
    public function search(Request $request, string $slug): Response
    {
        $viewer = $this->context->viewer($slug);
        $query = trim($request->query->getString('q'));
        $categories = $this->categories->findReadable($viewer);
        $categorySlug = $request->query->getString('kategorie');
        $category = null;
        foreach ($categories as $candidate) {
            if ($candidate->getSlug() === $categorySlug) {
                $category = $candidate;
            }
        }
        $period = $request->query->getString('zeitraum');
        $period = \array_key_exists($period, self::PERIODS) ? $period : 'alle';
        $since = self::PERIODS[$period];
        $topicsOnly = 'themen' === $request->query->getString('in');

        return $this->forum($viewer, 'community/search.html.twig', [
            'query' => $query,
            'categories' => $categories,
            'filter' => ['kategorie' => $category?->getSlug() ?? '', 'zeitraum' => $period, 'in' => $topicsOnly ? 'themen' : ''],
            'results' => '' === $query ? [] : $this->posts->search($viewer, $query, 50, $category, null === $since ? null : new \DateTimeImmutable($since), $topicsOnly),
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

    /** Latest notifications for the menu of the bell (a lazy Turbo frame, loaded when the menu opens). */
    #[Route('/benachrichtigungen/neueste', name: 'community_notifications_menu', methods: ['GET'])]
    public function notificationsMenu(Request $request, string $slug): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null === $viewer->member) {
            throw $this->createAccessDeniedException();
        }
        $items = array_values(array_filter($this->notifications->forMember($viewer->member, 12), static fn (CommunityNotification $n): bool => $viewer->canSeePost($n->getPost())));

        $response = $this->render('community/_notifications_menu.html.twig', [
            'slug' => $slug,
            'items' => \array_slice($items, 0, 8),
            'unread' => $this->notifications->countUnread($viewer->member),
            'back' => $this->safeBack($request->query->getString('back')),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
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
        // from the menu of the bell back to the page it was opened on
        $back = $this->safeBack($request->getPayload()->getString('back'));

        return null !== $back ? $this->redirect($back) : $this->redirectToRoute('community_notifications', ['slug' => $slug]);
    }

    /** A path on this site to go back to, or null (no open redirect). */
    private function safeBack(string $back): ?string
    {
        return str_starts_with($back, '/') && !str_starts_with($back, '//') && !str_contains($back, '\\') ? $back : null;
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
            'group' => null !== $category && CommunityAccess::Group === $category->getAccess() ? $this->groups->findForCategory($category) : null,
            'list' => $list,
            'kind' => $kind,
            'period' => $period,
            'topics' => $topics,
            'page' => $page,
            'pages' => null === $topics ? 1 : max(1, (int) ceil(\count($topics) / \App\Repository\CommunityTopicRepository::PER_PAGE)),
            'states' => null === $topics ? [] : $this->topics->topicUsers($viewer->member, $topics),
            'posters' => null === $topics ? [] : $this->posts->posters($topics),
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
     * @param FormInterface<mixed>|null $form     reply form with errors
     * @param int|null                  $target   number the page was opened at (the view scrolls there)
     * @param bool                      $readPage the whole page counts as read (paging without JavaScript)
     */
    private function showTopic(Request $request, Viewer $viewer, CommunityTopic $topic, int $page, CommunityMemberRepository $members, ?FormInterface $form = null, ?int $target = null, bool $readPage = false): Response
    {
        $total = $this->posts->countInTopic($viewer, $topic);
        $pages = max(1, (int) ceil($total / CommunityPostRepository::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $list = $this->posts->page($viewer, $topic, $page);

        $member = $viewer->member;
        $state = null;
        $lastRead = 0;
        if (null !== $member) {
            $lastRead = $this->topics->topicUser($topic, $member)?->getLastRead() ?? 0;
            $visible = 0;
            foreach ($list as $post) {
                if ($post->isVisible()) {
                    $visible = max($visible, $post->getNumber());
                }
            }
            $this->posting->read($topic, $member, $readPage ? $visible : min($visible, $target ?? 1));
            $state = $this->topics->topicUser($topic, $member);
        }

        if (null === $form && $viewer->canReply($topic)) {
            $form = $this->replyForm($viewer, $topic, $members, $this->prefill($request, $viewer, $topic));
        }

        return $this->forum($viewer, 'community/topic.html.twig', $this->postContext($viewer, $topic, $list) + [
            'page' => $page,
            'pages' => $pages,
            'state' => $state,
            'last_read' => $lastRead,
            'target' => $target,
            'stream' => $this->posts->stream($viewer, $topic),
            'form' => $form,
            'suggested' => $suggested = $this->suggested($viewer, $topic),
            'suggested_states' => $this->topics->topicUsers($member, $suggested),
            'internal_polls' => $this->isGranted(CommunityTopicVoter::INTERNAL, $topic) ? $this->polls->forCommunityTopic($topic) : null,
            'internal_projects' => $this->isGranted(CommunityTopicVoter::INTERNAL, $topic) ? $this->projectsFor($viewer) : [],
            'move_categories' => $viewer->moderator && CommunityAccess::Group !== $topic->getCategory()->getAccess() ? $this->categories->findForOrganization($viewer->getOrganization(), false) : [],
        ], null !== $form ? $this->status($form) : null);
    }

    /**
     * Projects of the organization the signed-in member can see (for internal topics).
     *
     * @return list<Project>
     */
    private function projectsFor(Viewer $viewer): array
    {
        $user = $this->getUser();
        if (!$viewer->orgMember || !$user instanceof User) {
            return [];
        }

        return array_values(array_filter($this->projects->findVisibleFor($user), static fn (Project $p): bool => $p->getOrganization() === $viewer->getOrganization()));
    }

    /**
     * Assigns an internal topic to a project of the organization (empty = none), like topics of the former internal forum.
     */
    /**
     * "Zur Kenntnis nehmen" in internal topics: request (author or moderation), confirm (members), remind the missing.
     */
    #[Route('/t/{id<\d+>}/kenntnis/{action<request|confirm|remind|stop>}', name: 'community_acknowledge', methods: ['POST'])]
    public function acknowledge(Request $request, string $slug, int $id, string $action, Acknowledgements $acknowledgements): Response
    {
        $viewer = $this->context->viewer($slug);
        $topic = $this->findTopic($viewer, $id);
        $this->denyAccessUnlessGranted(CommunityTopicVoter::INTERNAL, $topic);
        if (!$this->isCsrfTokenValid('acknowledge', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $user = $this->getUser();
        \assert($user instanceof User);
        $manage = $viewer->moderator || $viewer->isAuthor($topic->getAuthor());
        $this->addFlash('success', $acknowledgements->handle($topic, $user, $action, $manage) ?? throw $this->createAccessDeniedException());
        $this->em->flush();

        return $this->redirect($this->generateUrl('community_topic', ['slug' => $slug, 'id' => $topic->getId()]).'#acknowledge');
    }

    #[Route('/t/{id<\d+>}/projekt', name: 'community_topic_project', methods: ['POST'])]
    public function project(Request $request, string $slug, int $id): Response
    {
        $viewer = $this->context->viewer($slug);
        $topic = $this->findTopic($viewer, $id);
        $this->denyAccessUnlessGranted(CommunityTopicVoter::INTERNAL, $topic);
        if (!$this->isCsrfTokenValid('community', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $project = $this->projects->find($request->getPayload()->getInt('project'));
        if (null !== $project && !\in_array($project, $this->projectsFor($viewer), true)) {
            throw $this->createAccessDeniedException();
        }
        $topic->setProject($project);
        $this->em->flush();
        $this->addFlash('success', 'flash.saved');

        return $this->redirectToRoute('community_topic', ['slug' => $slug, 'id' => $topic->getId()]);
    }

    /**
     * Everything _post.html.twig needs for a list of posts of a topic.
     *
     * @param list<CommunityPost> $list
     *
     * @return array<string, mixed>
     */
    private function postContext(Viewer $viewer, CommunityTopic $topic, array $list): array
    {
        // "in reply to": answered posts that are not in the list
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

        return [
            'viewer' => $viewer,
            'slug' => $viewer->getSlug(),
            'topic' => $topic,
            'posts' => $list,
            'by_number' => $byNumber,
            'marks' => $this->posts->marks($viewer->member, $list),
            'reply_counts' => $this->posts->replyCounts($viewer, $topic, array_map(static fn (CommunityPost $p): int => $p->getNumber(), $list)),
            'can_reply' => $viewer->canReply($topic),
            'flag_counts' => $viewer->moderator ? $this->flagCounts($list) : [],
        ];
    }

    /**
     * "More topics" at the end of a topic: unread and new ones first, then the latest of the category and of the forum.
     *
     * @return list<CommunityTopic>
     */
    private function suggested(Viewer $viewer, CommunityTopic $topic): array
    {
        $sources = null === $viewer->member ? [] : [$this->topics->unread($viewer, null, 1), $this->topics->new($viewer, null, 1)];
        $sources[] = $this->topics->latest($viewer, $topic->getCategory(), 1);
        $sources[] = $this->topics->latest($viewer, null, 1);
        $list = [];
        foreach ($sources as $source) {
            foreach ($source as $candidate) {
                if ($candidate !== $topic && !$candidate->isDeleted()) {
                    $list[(int) $candidate->getId()] = $candidate;
                }
                if (5 === \count($list)) {
                    break 2;
                }
            }
        }

        return array_values($list);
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

    /**
     * Validation errors for the docked editor (fetch).
     *
     * @param FormInterface<mixed> $form
     */
    private function formErrors(FormInterface $form): Response
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            $errors[] = $error->getMessage();
        }

        return $this->json(['errors' => array_values(array_unique($errors))], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function allow(bool $allowed): void
    {
        if (!$allowed) {
            throw $this->createAccessDeniedException();
        }
    }

    /**
     * A post of a closed group with open reports: the forum moderation sees it in the review queue and may
     * decide on it, although it cannot read the group.
     */
    private function reportedGroupPost(Viewer $viewer, int $id): ?CommunityPost
    {
        if (!$viewer->forumModerator) {
            return null;
        }
        $post = $this->posts->find($id);
        $category = $post?->getTopic()->getCategory();
        if (null === $post || null === $category || CommunityAccess::Group !== $category->getAccess() || $category->getOrganization() !== $viewer->getOrganization()
            || [] === $this->posts->openFlags($post)) {
            return null;
        }

        return $post;
    }
}
