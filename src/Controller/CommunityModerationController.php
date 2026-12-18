<?php

declare(strict_types=1);

namespace App\Controller;

use App\Community\Viewer;
use App\Entity\CommunityCategory;
use App\Entity\CommunityMember;
use App\Enum\CommunityAccess;
use App\Form\Community\CategoryType;
use App\Form\Community\SuspendType;
use App\Repository\CommunityMemberRepository;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Moderation of the public forum: review queue (first posts, reports), members (trust, moderators, suspensions)
 * and categories. Categories and moderator rights only for administrators of the organization.
 */
#[Route('/p/{slug<[a-z0-9-]+>}/forum/moderation')]
final class CommunityModerationController extends AbstractCommunityController
{
    #[Route('', name: 'community_review', methods: ['GET'])]
    public function review(string $slug): Response
    {
        $viewer = $this->moderator($slug);
        $organization = $viewer->getOrganization();

        return $this->forum($viewer, 'community/moderation/review.html.twig', [
            'pending' => $this->posts->pending($organization),
            'flagged' => $this->posts->flagged($organization),
            // private messages: only the reported one, never the rest of the conversation
            'messages' => $this->conversations->reported($organization),
            'section' => 'review',
        ]);
    }

    /** Reported private message: keep it, or remove its text (a note stays in the conversation). */
    #[Route('/nachricht/{id<\d+>}/{action<keep|delete>}', name: 'community_message_review', methods: ['POST'])]
    public function messageReview(Request $request, string $slug, int $id, string $action): Response
    {
        $viewer = $this->moderator($slug);
        $this->checkToken($request, 'community');
        $message = $this->conversations->findReported($viewer->getOrganization(), $id);
        if (null === $message) {
            throw $this->createNotFoundException();
        }
        if ('delete' === $action) {
            $message->delete();
        }
        $message->markReviewed();
        $this->em->flush();
        $this->addFlash('success', 'delete' === $action ? 'community.review.message_deleted' : 'community.review.message_kept');

        return $this->redirectToRoute('community_review', ['slug' => $slug]);
    }

    #[Route('/mitglieder', name: 'community_members', methods: ['GET'])]
    public function members(Request $request, string $slug, CommunityMemberRepository $members): Response
    {
        $viewer = $this->moderator($slug);
        $query = trim($request->query->getString('q'));

        return $this->forum($viewer, 'community/moderation/members.html.twig', [
            'members' => $members->search($viewer->getOrganization(), $query),
            'query' => $query,
            'section' => 'members',
        ]);
    }

    #[Route('/mitglieder/{id<\d+>}/{action<moderator|unmoderator|trust|untrust|unsuspend>}', name: 'community_member_action', methods: ['POST'])]
    public function memberAction(Request $request, string $slug, int $id, string $action, CommunityMemberRepository $members): Response
    {
        $viewer = $this->moderator($slug);
        $this->checkToken($request, 'community');
        $member = $this->member($viewer, $id, $members);
        if (\in_array($action, ['moderator', 'unmoderator'], true) && !$viewer->admin) {
            throw $this->createAccessDeniedException();
        }
        match ($action) {
            'moderator', 'unmoderator' => $member->setModerator('moderator' === $action),
            'trust' => $member->setTrustLevel(max(1, $member->getTrustLevel())),
            'untrust' => $member->setTrustLevel(0),
            default => $member->suspend(null, null),
        };
        $this->em->flush();
        $this->addFlash('success', 'flash.saved');

        return $this->back($request, $this->generateUrl('community_members', ['slug' => $slug]));
    }

    #[Route('/mitglieder/{id<\d+>}/sperren', name: 'community_suspend', methods: ['GET', 'POST'])]
    public function suspend(Request $request, string $slug, int $id, CommunityMemberRepository $members): Response
    {
        $viewer = $this->moderator($slug);
        $member = $this->member($viewer, $id, $members);
        if ($viewer->isAuthor($member) || $member->getOrganization()->isAdmin($member->getUser())) {
            throw $this->createAccessDeniedException();
        }
        $form = $this->createForm(SuspendType::class, ['days' => 7]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $days = (int) $form->get('days')->getData();
            $member->suspend(new \DateTimeImmutable('+'.$days.' days'), (string) $form->get('reason')->getData())->setModerator(false);
            $this->em->flush();
            $this->addFlash('success', 'community.flash.suspended');

            return $this->redirectToRoute('community_user', ['slug' => $slug, 'username' => $member->getUsername()]);
        }

        return $this->forum($viewer, 'community/moderation/suspend.html.twig', ['form' => $form, 'member' => $member, 'section' => 'members'], $this->status($form));
    }

    #[Route('/kategorien', name: 'community_categories', methods: ['GET'])]
    public function categories(string $slug): Response
    {
        $viewer = $this->admin($slug);

        return $this->forum($viewer, 'community/moderation/categories.html.twig', [
            'list' => $this->categories->findForOrganization($viewer->getOrganization(), false),
            'section' => 'categories',
        ]);
    }

    #[Route('/kategorien/neu', name: 'community_category_new', methods: ['GET', 'POST'])]
    #[Route('/kategorien/{id<\d+>}', name: 'community_category_edit', methods: ['GET', 'POST'])]
    public function editCategory(Request $request, string $slug, ?int $id = null): Response
    {
        $viewer = $this->admin($slug);
        $organization = $viewer->getOrganization();
        $category = null === $id ? new CommunityCategory($organization) : $this->categories->find($id);
        // the category of a closed group is managed by its group
        if (null === $category || $category->getOrganization() !== $organization || CommunityAccess::Group === $category->getAccess()) {
            throw $this->createNotFoundException();
        }
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $existing = $this->categories->findBySlug($organization, $category->getSlug());
            if (null !== $existing && $existing !== $category) {
                $form->get('slug')->addError(new FormError($this->translator->trans('community.category.slug_taken')));
            } else {
                if (null === $category->getId()) {
                    $category->setPosition($this->categories->nextPosition($organization));
                    $this->em->persist($category);
                }
                $this->em->flush();
                $this->addFlash('success', 'flash.saved');

                return $this->redirectToRoute('community_categories', ['slug' => $slug]);
            }
        }
        if ($form->isSubmitted() && null !== $category->getId()) {
            $this->em->refresh($category);
        }

        return $this->forum($viewer, 'community/moderation/category_form.html.twig', [
            'form' => $form,
            'category' => $category,
            'section' => 'categories',
        ], $this->status($form));
    }

    #[Route('/kategorien/{id<\d+>}/{action<up|down|delete>}', name: 'community_category_action', methods: ['POST'])]
    public function categoryAction(Request $request, string $slug, int $id, string $action): Response
    {
        $viewer = $this->admin($slug);
        $this->checkToken($request, 'community');
        $list = $this->categories->findForOrganization($viewer->getOrganization(), false);
        $index = null;
        foreach ($list as $i => $category) {
            if ($category->getId() === $id) {
                $index = $i;
            }
        }
        if (null === $index) {
            throw $this->createNotFoundException();
        }
        $category = $list[$index];
        if ('delete' === $action) {
            $topics = (int) $this->em->createQuery('SELECT COUNT(t.id) FROM App\Entity\CommunityTopic t WHERE t.category = :category')
                ->setParameter('category', $category)->getSingleScalarResult();
            if (0 < $topics) {
                $this->addFlash('error', 'community.category.not_empty');
            } else {
                $this->em->remove($category);
                $this->em->flush();
                $this->addFlash('success', 'community.category.deleted');
            }

            return $this->redirectToRoute('community_categories', ['slug' => $slug]);
        }
        $other = $list[$index + ('up' === $action ? -1 : 1)] ?? null;
        if (null !== $other) {
            array_splice($list, $index, 1);
            array_splice($list, $index + ('up' === $action ? -1 : 1), 0, [$category]);
            foreach ($list as $position => $item) {
                $item->setPosition($position);
            }
            $this->em->flush();
        }

        return $this->redirectToRoute('community_categories', ['slug' => $slug]);
    }

    private function moderator(string $slug): Viewer
    {
        $viewer = $this->context->viewer($slug);
        $this->denyUnlessModerator($viewer);

        return $viewer;
    }

    private function admin(string $slug): Viewer
    {
        $viewer = $this->context->viewer($slug);
        if (!$viewer->admin) {
            throw $this->createAccessDeniedException();
        }

        return $viewer;
    }

    private function member(Viewer $viewer, int $id, CommunityMemberRepository $members): CommunityMember
    {
        $member = $members->find($id);
        if (null === $member || $member->getOrganization() !== $viewer->getOrganization() || $member->isDeleted()) {
            throw $this->createNotFoundException();
        }

        return $member;
    }
}
