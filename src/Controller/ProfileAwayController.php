<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Membership;
use App\Entity\User;
use App\Repository\OrganizationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * "Profil → Abwesenheit": away until a day, with a deputy per organization who takes new assignments.
 */
final class ProfileAwayController extends AbstractController
{
    #[Route('/profile/away', name: 'profile_away', methods: ['GET', 'POST'])]
    public function edit(Request $request, #[CurrentUser] User $user, OrganizationRepository $organizations, EntityManagerInterface $em, ClockInterface $clock): Response
    {
        $today = \DateTimeImmutable::createFromInterface($clock->now())->setTime(0, 0);
        $memberships = [];
        foreach ($organizations->findForUser($user) as $organization) {
            $membership = $organization->getMembership($user);
            if (null !== $membership) {
                $memberships[] = $membership;
            }
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('profile-away', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            if ($request->getPayload()->has('back')) {
                $user->setAwayUntil(null);
                $em->flush();
                $this->addFlash('success', 'profile.away.flash_back');

                return $this->redirectToRoute('profile_away');
            }
            $until = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->getPayload()->getString('until'));
            if (false === $until || $until < $today || $until > $today->modify('+1 year')) {
                $this->addFlash('error', 'profile.away.invalid_date');

                return $this->redirectToRoute('profile_away');
            }
            $deputies = $request->getPayload()->all('deputy');
            foreach ($memberships as $membership) {
                $id = (int) ($deputies[(int) $membership->getOrganization()->getId()] ?? 0);
                $deputy = null;
                foreach ($this->candidates($membership) as $candidate) {
                    if ($candidate->getId() === $id) {
                        $deputy = $candidate;
                    }
                }
                $membership->setDeputy($deputy);
            }
            $user->setAwayUntil($until);
            $em->flush();
            $this->addFlash('success', 'profile.away.flash_saved');

            return $this->redirectToRoute('profile_away');
        }

        return $this->render('profile/away.html.twig', [
            'section' => 'away',
            'away' => $user->isAway($today),
            'today' => $today,
            'rows' => array_map(fn (Membership $m): array => ['membership' => $m, 'candidates' => $this->candidates($m)], $memberships),
        ]);
    }

    /**
     * Full members of the organization except the person, by name.
     *
     * @return list<User>
     */
    private function candidates(Membership $membership): array
    {
        $users = array_values(array_filter($membership->getOrganization()->getMembers(), static fn (User $u): bool => $u !== $membership->getUser()));
        usort($users, static fn (User $a, User $b): int => strcasecmp($a->getName(), $b->getName()));

        return $users;
    }
}
