<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Search\GlobalSearch;
use App\Search\SpellingSuggester;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class SearchController extends AbstractController
{
    #[Route('/search', name: 'search', methods: ['GET'])]
    public function search(Request $request, #[CurrentUser] User $user, GlobalSearch $search, SpellingSuggester $spelling): Response
    {
        $query = trim($request->query->getString('q'));
        $groups = $search->search($user, $query);
        // nothing found: try the closest spelling of the words (?exakt=1 searches as typed)
        $corrected = null;
        if ([] === $groups && !$request->query->getBoolean('exakt') && null !== $suggestion = $spelling->suggest($user, $query)) {
            $groups = $search->search($user, $suggestion);
            $corrected = [] !== $groups ? $suggestion : null;
        }

        return $this->render('search/index.html.twig', [
            'query' => $query,
            'corrected' => $corrected,
            'groups' => $groups,
            'count' => array_sum(array_map(\count(...), $groups)),
            'too_short' => '' !== $query && mb_strlen($query) < GlobalSearch::MIN_LENGTH,
        ]);
    }
}
