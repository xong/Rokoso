<?php

declare(strict_types=1);

namespace App\Controller;

use App\Community\CommunityGroups;
use App\Community\Viewer;
use App\Entity\CommunityGroup;
use App\Entity\CommunityGroupInvite;
use App\Entity\CommunityGroupMember;
use App\Enum\CommunityGroupVisibility;
use App\Enum\CommunityWatch;
use App\Form\Community\GroupInviteType;
use App\Form\Community\GroupType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Closed groups of the public forum: list, create, group page with members and invitation links, joining.
 * Group contents are only read through the group's category ({@see Viewer::canRead()}).
 */
#[Route('/p/{slug<[a-z0-9-]+>}/forum/gruppen')]
final class CommunityGroupController extends AbstractCommunityController
{
    /** Session key: invitation link opened before signing in (used after sign-up and joining the forum) */
    public const string INVITE_SESSION = 'community_group_invite_';

    /** Session key: link just created, shown once on the group page (only its hash is stored) */
    private const string LINK_SESSION = 'community_group_link_';

    #[Route('', name: 'community_groups', methods: ['GET'])]
    public function index(string $slug, CommunityGroups $service): Response
    {
        $viewer = $this->context->viewer($slug);
        $member = $viewer->member;
        $mine = [];
        $listed = [];
        foreach ($this->groups->findVisible($viewer->getOrganization(), $member) as $group) {
            $membership = $viewer->groupMembership($group->getCategory());
            if (null !== $membership) {
                $mine[] = ['group' => $group, 'membership' => $membership];
            } else {
                $listed[] = $group;
            }
        }

        return $this->forum($viewer, 'community/group/index.html.twig', [
            'mine' => $mine,
            'listed' => $listed,
            'can_create' => $service->canCreate($viewer),
            // administrators see every group with name, size and leadership, but no content
            'all' => $viewer->admin ? $this->groups->findForOrganization($viewer->getOrganization()) : [],
            'list' => 'gruppen',
        ]);
    }

    #[Route('/neu', name: 'community_group_new', methods: ['GET', 'POST'])]
    public function new(Request $request, string $slug, CommunityGroups $service): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        if (!$service->canCreate($viewer)) {
            throw $this->createAccessDeniedException();
        }
        $form = $this->createForm(GroupType::class, ['visibility' => CommunityGroupVisibility::Hidden, 'membersInvite' => false]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{name: string, description: ?string, visibility: CommunityGroupVisibility, membersInvite: bool} $data */
            $data = $form->getData();
            $group = $service->create($viewer, trim($data['name']), $data['description'], $data['visibility'], $data['membersInvite']);
            $this->addFlash('success', 'community.group.flash.created');

            return $this->redirectToRoute('community_group', ['slug' => $slug, 'id' => $group->getId()]);
        }

        return $this->forum($viewer, 'community/group/form.html.twig', ['form' => $form, 'group' => null], $this->status($form));
    }

    #[Route('/{id<\d+>}', name: 'community_group', methods: ['GET'])]
    public function show(Request $request, string $slug, int $id, CommunityGroups $service): Response
    {
        $viewer = $this->context->viewer($slug);
        $group = $this->findGroup($viewer, $id);
        $membership = $viewer->groupMembership($group->getCategory());
        $owner = null !== $membership && $membership->isOwner();
        $active = null !== $membership && $membership->isActive();

        return $this->forum($viewer, 'community/group/show.html.twig', [
            'group' => $group,
            'membership' => $membership,
            'owner' => $owner,
            'members' => $active || $viewer->admin ? $this->groups->members($group) : [],
            'requests' => $owner ? $this->groups->members($group, true) : [],
            'invites' => $service->canInvite($viewer, $group) ? $this->groups->validInvites($group) : [],
            'can_invite' => $service->canInvite($viewer, $group),
            'invite_form' => $service->canInvite($viewer, $group) ? $this->createForm(GroupInviteType::class, ['days' => 14, 'approval' => true], [
                'action' => $this->generateUrl('community_group_invite', ['slug' => $slug, 'id' => $id]),
            ]) : null,
            // shown once after creating a link (only its hash is stored)
            'new_link' => $request->getSession()->remove(self::LINK_SESSION.$id),
            'levels' => [CommunityWatch::Watching, CommunityWatch::Normal, CommunityWatch::Muted],
            'list' => 'gruppen',
        ]);
    }

    #[Route('/{id<\d+>}/einstellungen', name: 'community_group_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, string $slug, int $id): Response
    {
        $viewer = $this->context->viewer($slug);
        $group = $this->findGroup($viewer, $id);
        $this->denyUnlessOwner($viewer, $group);
        $category = $group->getCategory();
        $form = $this->createForm(GroupType::class, [
            'name' => $category->getName(),
            'description' => $category->getDescription(),
            'visibility' => $group->getVisibility(),
            'membersInvite' => $group->isMembersInvite(),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{name: string, description: ?string, visibility: CommunityGroupVisibility, membersInvite: bool} $data */
            $data = $form->getData();
            $category->setName($data['name'])->setDescription($data['description']);
            $group->setVisibility($data['visibility'])->setMembersInvite($data['membersInvite']);
            $this->em->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('community_group', ['slug' => $slug, 'id' => $id]);
        }

        return $this->forum($viewer, 'community/group/form.html.twig', ['form' => $form, 'group' => $group, 'list' => 'gruppen'], $this->status($form));
    }

    /** Asks to join a listed group; the leadership confirms. */
    #[Route('/{id<\d+>}/anfragen', name: 'community_group_request', methods: ['POST'])]
    public function request(Request $request, string $slug, int $id, CommunityGroups $service): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $this->checkToken($request, 'community');
        $group = $this->findGroup($viewer, $id);
        $member = $viewer->member;
        \assert(null !== $member);
        if (!$group->isListed() || $group->isArchived() || !$viewer->canParticipate()) {
            throw $this->createAccessDeniedException();
        }
        $service->join($group, $member, true);
        $this->addFlash('success', 'community.group.flash.requested');

        return $this->redirectToRoute('community_group', ['slug' => $slug, 'id' => $id]);
    }

    #[Route('/{id<\d+>}/verlassen', name: 'community_group_leave', methods: ['POST'])]
    public function leave(Request $request, string $slug, int $id, CommunityGroups $service): Response
    {
        $viewer = $this->context->viewer($slug);
        $this->checkToken($request, 'community');
        $group = $this->findGroup($viewer, $id);
        $membership = $viewer->groupMembership($group->getCategory()) ?? throw $this->createNotFoundException();
        if (!$service->remove($membership)) {
            $this->addFlash('error', 'community.group.flash.last_owner');

            return $this->redirectToRoute('community_group', ['slug' => $slug, 'id' => $id]);
        }
        $this->addFlash('success', 'community.group.flash.left');

        return $this->redirectToRoute('community_groups', ['slug' => $slug]);
    }

    #[Route('/{id<\d+>}/benachrichtigungen', name: 'community_group_level', methods: ['POST'])]
    public function level(Request $request, string $slug, int $id): Response
    {
        $viewer = $this->context->viewer($slug);
        $this->checkToken($request, 'community');
        $group = $this->findGroup($viewer, $id);
        $membership = $viewer->groupMembership($group->getCategory());
        if (null === $membership || !$membership->isActive()) {
            throw $this->createNotFoundException();
        }
        $level = CommunityWatch::tryFrom($request->getPayload()->getString('level')) ?? throw $this->createNotFoundException();
        $membership->setLevel($level);
        $this->em->flush();
        $this->addFlash('success', 'flash.saved');

        return $this->back($request, $this->generateUrl('community_group', ['slug' => $slug, 'id' => $id]));
    }

    #[Route('/{id<\d+>}/mitglied/{member<\d+>}/{action<confirm|decline|remove|owner|unowner>}', name: 'community_group_member', methods: ['POST'])]
    public function memberAction(Request $request, string $slug, int $id, int $member, string $action, CommunityGroups $service): Response
    {
        $viewer = $this->context->viewer($slug);
        $this->checkToken($request, 'community');
        $group = $this->findGroup($viewer, $id);
        $this->denyUnlessOwner($viewer, $group);
        $membership = $this->em->getRepository(CommunityGroupMember::class)->find($member);
        if (null === $membership || $membership->getGroup() !== $group) {
            throw $this->createNotFoundException();
        }
        if ('confirm' === $action) {
            $service->confirm($membership);
            $done = true;
        } else {
            $done = 'owner' === $action || 'unowner' === $action ? $service->setOwner($membership, 'owner' === $action) : $service->remove($membership);
        }
        $this->addFlash($done ? 'success' : 'error', $done ? 'community.group.flash.'.$action : 'community.group.flash.last_owner');

        return $this->redirectToRoute('community_group', ['slug' => $slug, 'id' => $id]);
    }

    #[Route('/{id<\d+>}/einladung', name: 'community_group_invite', methods: ['POST'])]
    public function invite(Request $request, string $slug, int $id, CommunityGroups $service): Response
    {
        $viewer = $this->context->viewer($slug);
        $group = $this->findGroup($viewer, $id);
        $member = $viewer->member;
        if (null === $member || !$service->canInvite($viewer, $group)) {
            throw $this->createAccessDeniedException();
        }
        $form = $this->createForm(GroupInviteType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{days: int, maxUses: ?int, approval: bool} $data */
            $data = $form->getData();
            // members (not the leadership) only hand out links that the leadership confirms
            $approval = $data['approval'] || !$viewer->isGroupOwner($group->getCategory());
            $token = $service->invite($group, $member, (int) $data['days'], $data['maxUses'], $approval);
            $request->getSession()->set(self::LINK_SESSION.$id, $this->generateUrl('community_group_join', ['slug' => $slug, 'token' => $token], UrlGeneratorInterface::ABSOLUTE_URL));
        } else {
            $this->addFlash('error', 'community.group.flash.invite_invalid');
        }

        return $this->redirectToRoute('community_group', ['slug' => $slug, 'id' => $id, '_fragment' => 'einladen']);
    }

    #[Route('/{id<\d+>}/einladung/{invite<\d+>}/widerrufen', name: 'community_group_invite_revoke', methods: ['POST'])]
    public function revoke(Request $request, string $slug, int $id, int $invite, CommunityGroups $service): Response
    {
        $viewer = $this->context->viewer($slug);
        $this->checkToken($request, 'community');
        $group = $this->findGroup($viewer, $id);
        $link = $this->em->getRepository(CommunityGroupInvite::class)->find($invite);
        if (null === $link || $link->getGroup() !== $group) {
            throw $this->createNotFoundException();
        }
        // the leadership revokes every link, members their own
        if (!$viewer->isGroupOwner($group->getCategory()) && !($service->canInvite($viewer, $group) && $viewer->isAuthor($link->getCreatedBy()))) {
            throw $this->createAccessDeniedException();
        }
        $link->revoke();
        $this->em->flush();
        $this->addFlash('success', 'community.group.flash.revoked');

        return $this->redirectToRoute('community_group', ['slug' => $slug, 'id' => $id, '_fragment' => 'einladen']);
    }

    #[Route('/{id<\d+>}/{action<archive|unarchive|delete>}', name: 'community_group_action', methods: ['POST'])]
    public function action(Request $request, string $slug, int $id, string $action, CommunityGroups $service): Response
    {
        $viewer = $this->context->viewer($slug);
        $this->checkToken($request, 'community');
        $group = $this->findGroup($viewer, $id);
        // the organization answers for the forum, so its administrators may close a group without reading it
        if (!$viewer->admin) {
            $this->denyUnlessOwner($viewer, $group);
        }
        if ('delete' === $action) {
            if ($request->getPayload()->getString('confirm') !== $group->getName()) {
                $this->addFlash('error', 'community.group.flash.confirm_name');

                return $this->redirectToRoute('community_group', ['slug' => $slug, 'id' => $id]);
            }
            $service->delete($group);
            $this->addFlash('success', 'community.group.flash.deleted');

            return $this->redirectToRoute('community_groups', ['slug' => $slug]);
        }
        $service->archive($group, 'archive' === $action);
        $this->addFlash('success', 'community.group.flash.'.$action);

        return $this->redirectToRoute('community_group', ['slug' => $slug, 'id' => $id]);
    }

    /**
     * Invitation link: shows the group; signing in or signing up keeps the link in the session,
     * so joining continues afterwards. GET only shows a button (link previews must not join).
     */
    #[Route('/einladung/{token<[a-f0-9]{32}>}', name: 'community_group_join', methods: ['GET', 'POST'])]
    public function join(Request $request, string $slug, string $token, CommunityGroups $service): Response
    {
        $viewer = $this->context->viewer($slug);
        $invite = $this->groups->findInvite($token);
        if (null === $invite || $invite->getGroup()->getOrganization() !== $viewer->getOrganization() || !$invite->isValid()) {
            $request->getSession()->remove(self::INVITE_SESSION.$slug);

            return $this->forum($viewer, 'community/message.html.twig', ['title' => 'community.group.invite.title', 'text' => 'community.group.invite.invalid'], new Response(null, Response::HTTP_NOT_FOUND));
        }
        $group = $invite->getGroup();
        $member = $viewer->member;
        if (null === $member) {
            $request->getSession()->set(self::INVITE_SESSION.$slug, $token);

            return $this->forum($viewer, 'community/group/join.html.twig', ['group' => $group, 'invite' => $invite, 'token' => $token]);
        }
        $existing = $viewer->groupMembership($group->getCategory());
        if (null !== $existing && $existing->isActive()) {
            $request->getSession()->remove(self::INVITE_SESSION.$slug);

            return $this->redirectToRoute('community_category', ['slug' => $slug, 'category' => $group->getCategory()->getSlug()]);
        }
        if (!$request->isMethod('POST')) {
            return $this->forum($viewer, 'community/group/join.html.twig', ['group' => $group, 'invite' => $invite, 'token' => $token, 'pending' => null !== $existing]);
        }
        $this->checkToken($request, 'community');
        $request->getSession()->remove(self::INVITE_SESSION.$slug);
        $membership = $service->joinWithInvite($invite, $member);
        if (null === $membership) {
            throw $this->createNotFoundException();
        }
        if ($membership->isPending()) {
            $this->addFlash('success', 'community.group.flash.requested');

            return $this->redirectToRoute('community_group', ['slug' => $slug, 'id' => $group->getId()]);
        }
        $this->addFlash('success', 'community.group.flash.joined');

        return $this->redirectToRoute('community_category', ['slug' => $slug, 'category' => $group->getCategory()->getSlug()]);
    }

    /**
     * A group the viewer may know of: member (also pending), listed, or administrator of the organization.
     */
    private function findGroup(Viewer $viewer, int $id): CommunityGroup
    {
        $group = $this->groups->find($id);
        if (null === $group || $group->getOrganization() !== $viewer->getOrganization()
            || (!$group->isListed() && null === $viewer->groupMembership($group->getCategory()) && !$viewer->admin)) {
            throw $this->createNotFoundException();
        }

        return $group;
    }

    private function denyUnlessOwner(Viewer $viewer, CommunityGroup $group): void
    {
        if (!$viewer->isGroupOwner($group->getCategory())) {
            throw $this->createAccessDeniedException();
        }
    }
}
