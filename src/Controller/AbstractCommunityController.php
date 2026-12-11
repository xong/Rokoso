<?php

declare(strict_types=1);

namespace App\Controller;

use App\Community\CommunityContext;
use App\Community\CommunityPosting;
use App\Community\Viewer;
use App\Entity\CommunityCategory;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Repository\CommunityCategoryRepository;
use App\Repository\CommunityNotificationRepository;
use App\Repository\CommunityPostRepository;
use App\Repository\CommunityTopicRepository;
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
        $response = $this->render($template, $parameters + [
            'settings' => $viewer->settings,
            'viewer' => $viewer,
            'wide' => true,
            'forum' => [
                'categories' => $this->categories->findReadable($viewer),
                'notifications' => null === $member ? 0 : $this->notifications->countUnread($member),
                'new' => $this->topics->countNew($viewer),
                'unread' => $this->topics->countUnread($viewer),
                'review' => $viewer->moderator ? $this->posts->countReview($viewer->getOrganization()) : 0,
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

    protected function findTopic(Viewer $viewer, int $id): CommunityTopic
    {
        $topic = $this->topics->find($id);
        if (null === $topic || !$viewer->canSee($topic)) {
            throw $this->createNotFoundException();
        }

        return $topic;
    }

    protected function findPost(Viewer $viewer, int $id): CommunityPost
    {
        $post = $this->posts->find($id);
        if (null === $post || !$viewer->canSeePost($post)) {
            throw $this->createNotFoundException();
        }

        return $post;
    }

    protected function findCategory(Viewer $viewer, string $slug): CommunityCategory
    {
        $category = $this->categories->findBySlug($viewer->getOrganization(), $slug);
        if (null === $category || !$viewer->canRead($category)) {
            throw $this->createNotFoundException();
        }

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

    /** Internal target after signing in / joining (only forum paths of this page). */
    protected function next(Request $request, Viewer $viewer): string
    {
        $next = $request->query->getString('next');
        $prefix = $this->generateUrl('community_index', ['slug' => $viewer->getSlug()]);

        return str_starts_with($next, $prefix) && !str_contains($next, '//') ? $next : $prefix;
    }
}
