<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Invitation;
use App\Entity\JoinRequest;
use App\Entity\Organization;
use App\Entity\User;
use App\Enum\NotificationType;
use App\Enum\OrganizationRole;
use App\Notification\NotificationCenter;
use App\Repository\OrganizationRepository;
use App\Security\Voter\OrganizationVoter;
use App\Service\InvitationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * Join link of an organization: one link for a circular to many people. Invited addresses join right away,
 * everybody else asks and an admin decides.
 */
final class JoinController extends AbstractController
{
    use TargetPathTrait;

    public function __construct(
        private readonly OrganizationRepository $organizations,
        private readonly EntityManagerInterface $em,
        private readonly InvitationManager $invitations,
        private readonly NotificationCenter $notifications,
    ) {
    }

    #[Route('/join/{token<[0-9a-f]{32}>}', name: 'join_show', methods: ['GET'])]
    public function show(Request $request, string $token): Response
    {
        $organization = $this->organizations->findOneBy(['joinToken' => $token]);
        $user = $this->getUser();
        if (null !== $organization && !$user instanceof User) {
            $this->saveTargetPath($request->getSession(), 'main', $request->getUri());
        }

        return $this->render('join/show.html.twig', [
            'organization' => $organization,
            'token' => $token,
            'member' => $user instanceof User && null !== $organization?->getMembership($user),
            'invited' => $user instanceof User && null !== $organization && null !== $this->invitationFor($organization, $user),
            'pending' => $user instanceof User && null !== $organization && null !== $this->requestOf($organization, $user),
        ]);
    }

    #[Route('/join/{token<[0-9a-f]{32}>}', name: 'join_request', methods: ['POST'])]
    #[IsCsrfTokenValid('join')]
    public function join(Request $request, string $token, #[CurrentUser] ?User $user): Response
    {
        $organization = $this->organizations->findOneBy(['joinToken' => $token]);
        if (null === $organization) {
            throw $this->createNotFoundException();
        }
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }
        if (null !== $organization->getMembership($user)) {
            return $this->redirectToRoute('organization_show', ['id' => $organization->getId()]);
        }
        // invited with this address: no need to ask
        $invitation = $this->invitationFor($organization, $user);
        if (null !== $invitation) {
            $this->invitations->join($invitation, $user);
            $this->addFlash('success', 'invitation.joined');

            return $this->redirectToRoute('organization_show', ['id' => $organization->getId()]);
        }
        if (null === $this->requestOf($organization, $user)) {
            $note = trim($request->getPayload()->getString('note'));
            $this->em->persist(new JoinRequest($organization, $user, '' === $note ? null : mb_substr($note, 0, 300)));
            $this->notifications->notify($organization->getAdmins(), NotificationType::JoinRequest, $organization->getName(),
                $this->generateUrl('organization_show', ['id' => $organization->getId(), 'tab' => 'members', '_fragment' => 'join-requests']), $user);
            $this->em->flush();
        }
        $this->addFlash('success', 'join.requested');

        return $this->redirectToRoute('join_show', ['token' => $token]);
    }

    /** Admin: accept (as member) or decline a request. */
    #[Route('/organizations/{id<\d+>}/join-requests/{joinRequest<\d+>}', name: 'join_decide', methods: ['POST'])]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    #[IsCsrfTokenValid('join-decide')]
    public function decide(Request $request, Organization $organization, JoinRequest $joinRequest, #[CurrentUser] User $admin): Response
    {
        if ($joinRequest->getOrganization() !== $organization) {
            throw $this->createNotFoundException();
        }
        if ('accept' === $request->getPayload()->getString('decision')) {
            $membership = $organization->findMembership($joinRequest->getUser());
            if (null === $membership) {
                $organization->addMember($joinRequest->getUser(), OrganizationRole::Member);
            } elseif (!$membership->isFull()) {
                $membership->setRole(OrganizationRole::Member)->setTermEndsOn(null);
            }
            $this->notifications->notify([$joinRequest->getUser()], NotificationType::Invitation, $organization->getName(),
                $this->generateUrl('organization_show', ['id' => $organization->getId()]), $admin);
            $this->addFlash('success', 'join.accepted');
        } else {
            $this->addFlash('success', 'join.declined');
        }
        $this->em->remove($joinRequest);
        $this->em->flush();

        return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members', '_fragment' => 'join-requests']);
    }

    /** Admin: switch the join link on (new link) or off. */
    #[Route('/organizations/{id<\d+>}/join-link', name: 'join_link', methods: ['POST'])]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    #[IsCsrfTokenValid('join-link')]
    public function link(Request $request, Organization $organization): Response
    {
        if ('off' === $request->getPayload()->getString('action')) {
            $organization->disableJoinLink();
        } else {
            $organization->renewJoinToken();
        }
        $this->em->flush();
        $this->addFlash('success', 'flash.saved');

        return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members', '_fragment' => 'join-link']);
    }

    private function invitationFor(Organization $organization, User $user): ?Invitation
    {
        $invitation = $this->em->getRepository(Invitation::class)->findOneBy(['organization' => $organization, 'email' => $user->getEmail()]);

        return null !== $invitation && !$invitation->isExpired() ? $invitation : null;
    }

    private function requestOf(Organization $organization, User $user): ?JoinRequest
    {
        return $this->em->getRepository(JoinRequest::class)->findOneBy(['organization' => $organization, 'user' => $user]);
    }
}
