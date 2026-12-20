<?php

declare(strict_types=1);

namespace App\Controller;

use App\Community\CommunityContext;
use App\Community\CommunityForums;
use App\Community\CommunityPosting;
use App\Community\Viewer;
use App\Entity\CommunityCategory;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Repository\CommunityCategoryRepository;
use App\Repository\CommunityConversationRepository;
use App\Repository\CommunityGroupRepository;
use App\Repository\CommunityNotificationRepository;
use App\Repository\CommunityPostRepository;
use App\Repository\CommunityTopicRepository;
use App\Repository\OrganizationRepository;
use App\Repository\PollRepository;
use App\Repository\ProjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Shared parts of the public forum pages (/p/{slug}/forum): finding the viewer, topics and posts,
 * the header data (counters, categories) and the access checks.
 */
abstract class AbstractCommunityController extends AbstractController
{
    public function __construct(
        protected readonly CommunityContext $context,
        protected readonly CommunityPosting $posting,
        protected readonly CommunityTopicRepository $topics,
        protected readonly CommunityPostRepository $posts,
        protected readonly CommunityCategoryRepository $categories,
        protected readonly CommunityNotificationRepository $notifications,
        protected readonly EntityManagerInterface $em,
        protected readonly TranslatorInterface $translator,
        protected readonly CommunityGroupRepository $groups,
        protected readonly CommunityForums $forums,
        protected readonly OrganizationRepository $organizations,
        protected readonly CommunityConversationRepository $conversations,
        protected readonly PollRepository $polls,
        protected readonly ProjectRepository $projects,
    ) {
    }

    /**
     * Renders a forum page with the header data.
     *
     * @param array<string, mixed> $parameters
     */
    protected function forum(Viewer $viewer, string $template, array $parameters = [], ?Response $response = null): Response
    {
        $member = $viewer->member;
        $account = $this->context->account();
        $response = $this->render($template, $parameters + [
            'settings' => $viewer->settings,
            'viewer' => $viewer,
            'wide' => true,
            'forum' => [
                'categories' => $this->categories->findReadable($viewer),
                'notifications' => null === $member ? 0 : $this->notifications->countUnread($member),
                // private conversations with something new
                'messages' => null === $member ? 0 : $this->conversations->countUnread($member),
                'new' => $this->topics->countNew($viewer),
                'unread' => $this->topics->countUnread($viewer),
                'review' => $viewer->forumModerator ? $this->posts->countReview($viewer->getOrganization()) + $this->conversations->countReported($viewer->getOrganization()) : 0,
                // requests waiting for the groups I lead
                'requests' => null === $member ? 0 : $this->groups->countRequestsFor($member),
                // the other forums of the account (switch in the account menu)
                'others' => null === $member ? [] : array_values(array_filter(
                    $this->forums->forUser($member->getUser()),
                    static fn ($forum): bool => $forum->member->getId() !== $member->getId(),
                )),
                // parents without an organization have no "Heute": the menu leads to the overview of their forums
                'forum_only' => null !== $member && $this->forums->isForumOnly($member->getUser()),
                // the way back into the app: "Zur App" in the header and one entry per organization in the account menu
                'organizations' => null === $account ? [] : $this->organizations->findForUser($account),
            ],
        ], $response);
        // personal pages and drafts: not cached by proxies, never indexed while the forum is a preview
        if ($viewer->loggedIn) {
            $response->setPrivate();
        }
        if (!$viewer->settings->offers('forum')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    /**
     * 422 when a form was sent with errors (Turbo then shows the page with the errors).
     *
     * @param FormInterface<mixed> ...$forms
     */
    protected function status(FormInterface ...$forms): ?Response
    {
        foreach ($forms as $form) {
            if ($form->isSubmitted() && !$form->isValid()) {
                return new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        return null;
    }

    /**
     * The topic, if the viewer may see it. The viewer is then scoped to its category ({@see Viewer::in()}):
     * inside a closed group its leadership moderates, not the forum moderation.
     */
    protected function findTopic(Viewer &$viewer, int $id): CommunityTopic
    {
        $topic = $this->topics->find($id);
        if (null === $topic || !$viewer->canSee($topic)) {
            throw $this->createNotFoundException();
        }
        $viewer = $viewer->in($topic->getCategory());

        return $topic;
    }

    /** The post, if the viewer may see it; scopes the viewer like {@see self::findTopic()}. */
    protected function findPost(Viewer &$viewer, int $id): CommunityPost
    {
        $post = $this->posts->find($id);
        if (null === $post || !$viewer->canSeePost($post)) {
            throw $this->createNotFoundException();
        }
        $viewer = $viewer->in($post->getTopic()->getCategory());

        return $post;
    }

    /** The category, if the viewer may read it; scopes the viewer like {@see self::findTopic()}. */
    protected function findCategory(Viewer &$viewer, string $slug): CommunityCategory
    {
        $category = $this->categories->findBySlug($viewer->getOrganization(), $slug);
        if (null === $category || !$viewer->canRead($category)) {
            throw $this->createNotFoundException();
        }
        $viewer = $viewer->in($category);

        return $category;
    }

    /**
     * Writing needs a forum profile: anonymous people go to the sign-in, logged-in accounts to joining.
     */
    protected function needsProfile(Viewer $viewer, Request $request): ?Response
    {
        if (null !== $viewer->member) {
            return null;
        }
        $route = $viewer->loggedIn ? 'community_join' : 'community_login';

        return $this->redirectToRoute($route, ['slug' => $viewer->getSlug(), 'next' => $request->getPathInfo()]);
    }

    protected function denyUnlessModerator(Viewer $viewer): void
    {
        if (!$viewer->moderator) {
            throw $this->createAccessDeniedException();
        }
    }

    protected function checkToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    /** URL of a post (page of the topic containing it, with anchor). */
    protected function postUrl(Viewer $viewer, CommunityPost $post): string
    {
        return $this->generateUrl('community_topic', ['slug' => $viewer->getSlug(), 'id' => $post->getTopic()->getId(), 'number' => $post->getNumber()]).'#post-'.$post->getNumber();
    }

    /** Back to the forum page the button was on (same host only), else to the fallback. */
    protected function back(Request $request, string $fallback): RedirectResponse
    {
        $referer = (string) $request->headers->get('referer');

        return $this->redirect(str_starts_with($referer, $request->getSchemeAndHttpHost().'/p/') ? $referer : $fallback);
    }

    /** Address of a group invitation opened before signing in (kept in the session). */
    protected function pendingInvite(Request $request, Viewer $viewer): ?string
    {
        $token = $request->hasSession() ? $request->getSession()->get(CommunityGroupController::INVITE_SESSION.$viewer->getSlug()) : null;

        return \is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token)
            ? $this->generateUrl('community_group_join', ['slug' => $viewer->getSlug(), 'token' => $token])
            : null;
    }

    /** Internal target after signing in / joining (only forum paths of this page). */
    protected function next(Request $request, Viewer $viewer): string
    {
        $next = $request->query->getString('next');
        $prefix = $this->generateUrl('community_index', ['slug' => $viewer->getSlug()]);
        // an invitation link opened before signing in continues afterwards
        if ('' === $next && null !== $invite = $this->pendingInvite($request, $viewer)) {
            return $invite;
        }

        return str_starts_with($next, $prefix) && !str_contains($next, '//') ? $next : $prefix;
    }
}
