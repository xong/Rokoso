<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\NavUsage;
use App\Twig\Components\Sidebar;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * "Profil → Menü": each menu item automatic (by use), always in the menu or under "Weitere Bereiche".
 */
final class ProfileNavigationController extends AbstractController
{
    #[Route('/profile/navigation', name: 'profile_navigation', methods: ['GET', 'POST'])]
    public function edit(Request $request, #[CurrentUser] User $user, Sidebar $sidebar, NavUsage $usage, EntityManagerInterface $em): Response
    {
        $items = $sidebar->getMovableItems();

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('profile-navigation', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $chosen = $request->getPayload()->all('layout');
            $layout = $request->getPayload()->has('reset') ? [] : $user->getNavLayout();
            if (!$request->getPayload()->has('reset')) {
                foreach ($items as $item) {
                    $route = (string) $item['route'];
                    $value = $chosen[$route] ?? null;
                    // without automatic mode "show" is the default and needs no entry
                    if (NavUsage::MORE === $value || (NavUsage::SHOW === $value && NavUsage::isAutomatic($route))) {
                        $layout[$route] = $value;
                    } else {
                        unset($layout[$route]);
                    }
                }
            }
            $user->setNavLayout($layout);
            $em->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('profile_navigation');
        }

        $unused = $usage->unusedRoutes($user);

        return $this->render('profile/navigation.html.twig', [
            'section' => 'navigation',
            'items' => array_map(static fn (array $item): array => $item + [
                'automatic' => NavUsage::isAutomatic((string) $item['route']),
                'unused' => \in_array($item['route'], $unused, true),
                'choice' => $user->getNavLayout()[$item['route']] ?? (NavUsage::isAutomatic((string) $item['route']) ? 'auto' : NavUsage::SHOW),
            ], $items),
        ]);
    }
}
