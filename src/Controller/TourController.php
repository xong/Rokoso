<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Organization;
use App\Entity\User;
use App\Repository\OrganizationRepository;
use App\Twig\Components\Sidebar;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Guided tour for new people: four short pages (welcome, the menu, staying informed, getting started), offered on
 * "Heute" until finished or skipped ({@see User::getTourDoneAt()}).
 */
final class TourController extends AbstractController
{
    public const int STEPS = 4;

    #[Route('/tour/{step<\d+>}', name: 'tour', methods: ['GET'], defaults: ['step' => 1])]
    public function show(int $step, #[CurrentUser] User $user, Sidebar $sidebar, OrganizationRepository $organizations): Response
    {
        if ($step < 1 || $step > self::STEPS) {
            return $this->redirectToRoute('tour');
        }

        $own = $organizations->findForUser($user);
        $items = [];
        foreach ($sidebar->getGroups() as $group) {
            foreach ($group['items'] as $item) {
                $items[] = $item;
            }
        }

        return $this->render('tour/show.html.twig', [
            'step' => $step,
            'steps' => self::STEPS,
            'organizations' => $own,
            'admin' => [] !== array_filter($own, static fn (Organization $o): bool => $o->isAdmin($user)),
            'menu_items' => array_values(array_filter($items, static fn (array $i): bool => !$i['more'])),
            'more_items' => array_values(array_filter($items, static fn (array $i): bool => (bool) $i['more'])),
        ]);
    }

    /** Finish or skip the tour: the card on "Heute" disappears. */
    #[Route('/tour/done', name: 'tour_done', methods: ['POST'])]
    public function done(Request $request, #[CurrentUser] User $user, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('tour', $request->getPayload()->getString('_token'))) {
            $user->setTourDoneAt(new \DateTimeImmutable());
            $em->flush();
        }

        return $this->redirectToRoute('home');
    }
}
