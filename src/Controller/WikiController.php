<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Comment;
use App\Entity\Organization;
use App\Entity\Poll;
use App\Entity\User;
use App\Entity\WikiPage;
use App\Entity\WikiRevision;
use App\Enum\Feature;
use App\Enum\PollKind;
use App\Form\WikiPageFormType;
use App\Notification\ActivityNotifier;
use App\Poll\PollService;
use App\Repository\CommentRepository;
use App\Repository\OrganizationRepository;
use App\Repository\WikiPageRepository;
use App\Security\Voter\WikiVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Knowledge base (handbook) per organization: nested Markdown pages with revisions. Statements (Stellungnahmen) are
 * pages written together: comments per paragraph, then a circular vote whose resolution holds the adopted text.
 */
#[Route('/knowledge')]
final class WikiController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly WikiPageRepository $pages,
        private readonly OrganizationRepository $organizations,
        private readonly CommentRepository $comments,
    ) {
    }

    #[Route('', name: 'wiki_index')]
    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        $recent = $this->pages->findVisibleFor($user);
        usort($recent, static fn (WikiPage $a, WikiPage $b): int => $b->getUpdatedAt() <=> $a->getUpdatedAt());

        return $this->render('wiki/index.html.twig', ['recent' => \array_slice($recent, 0, 8)] + $this->listContext($request, $user));
    }

    #[Route('/{id<\d+>}', name: 'wiki_show')]
    #[IsGranted(WikiVoter::EDIT, 'page')]
    public function show(Request $request, WikiPage $page, #[CurrentUser] User $user): Response
    {
        $context = ['page' => $page];
        if ($page->isStatement()) {
            $context += $this->assignComments($page, $this->comments->forTarget($page)) + [
                'can_vote' => \in_array($page->getStatementStatus(), ['draft', 'rejected'], true) && '' !== trim($page->getBody())
                    && \in_array($page->getOrganization(), $this->organizations->findForUser($user, Feature::Polls), true),
                'comment_paragraph' => $request->query->has('paragraph') ? $request->query->getInt('paragraph') : null,
                'default_deadline' => new \DateTimeImmutable('+7 days'),
            ];
        }

        return $this->render('wiki/show.html.twig', $context + $this->listContext($request, $user, $page));
    }

    /**
     * Comment on a statement, on the whole text or on one paragraph (payload paragraph = index, empty = whole text).
     */
    #[Route('/{id<\d+>}/comment', name: 'wiki_comment', methods: ['POST'])]
    #[IsGranted(WikiVoter::EDIT, 'page')]
    #[IsCsrfTokenValid('wiki-comment')]
    public function comment(Request $request, WikiPage $page, ActivityNotifier $notifier, #[CurrentUser] User $user): Response
    {
        $paragraph = $request->getPayload()->getString('paragraph');
        $comment = Comment::onWikiPage($page, $user, '' === $paragraph ? null : (int) $paragraph)->setBody($request->getPayload()->getString('body'));
        if ($page->isStatement() && '' !== $comment->getBody()) {
            $this->em->persist($comment);
            $this->em->flush();
            $notifier->commentAdded($comment, $user);
            $this->em->flush();
        }
        $anchor = null === $comment->getParagraph() ? 'comments' : 'p-'.$comment->getParagraph();

        return $this->redirect($this->generateUrl('wiki_show', ['id' => $page->getId()]).'#'.$anchor);
    }

    #[Route('/{id<\d+>}/comment/{comment<\d+>}/delete', name: 'wiki_comment_delete', methods: ['POST'])]
    #[IsGranted(WikiVoter::EDIT, 'page')]
    #[IsCsrfTokenValid('wiki-comment')]
    public function deleteComment(WikiPage $page, Comment $comment, #[CurrentUser] User $user): Response
    {
        if ($comment->getWikiPage() !== $page || $comment->getAuthor() !== $user) {
            throw $this->createAccessDeniedException();
        }
        $this->em->remove($comment);
        $this->em->flush();

        return $this->redirect($this->generateUrl('wiki_show', ['id' => $page->getId()]).'#comments');
    }

    /**
     * Puts a statement to a circular vote (yes/no/abstain) until the given day; the text at this moment becomes the
     * text of the resolution, so the page is locked while the vote runs.
     */
    #[Route('/{id<\d+>}/vote', name: 'wiki_statement_vote', methods: ['POST'])]
    #[IsGranted(WikiVoter::EDIT, 'page')]
    #[IsCsrfTokenValid('wiki-statement')]
    public function vote(Request $request, WikiPage $page, PollService $polls, TranslatorInterface $translator, #[CurrentUser] User $user): Response
    {
        $organization = $page->getOrganization();
        if (!$page->isStatement() || !\in_array($page->getStatementStatus(), ['draft', 'rejected'], true) || '' === trim($page->getBody())
            || !\in_array($organization, $this->organizations->findForUser($user, Feature::Polls), true)) {
            throw $this->createAccessDeniedException();
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->getPayload()->getString('deadline'));
        $today = new \DateTimeImmutable('today');
        if (false === $day || $day < $today || $day > $today->modify('+90 days')) {
            $this->addFlash('error', 'wiki.statement.deadline_invalid');

            return $this->redirectToRoute('wiki_show', ['id' => $page->getId()]);
        }
        $poll = new Poll($organization, $user)
            ->setKind(PollKind::Decision)
            ->setCircular(true)
            ->setTitle($translator->trans('wiki.statement.poll_title', ['%title%' => $page->getTitle()]))
            ->setDescription($page->getBody())
            ->setDeadline($day->setTime(23, 59));
        $polls->create($poll, [], [], $user);
        $page->setStatementPoll($poll);
        $this->em->flush();
        $this->addFlash('success', 'wiki.statement.vote_started');

        return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
    }

    /**
     * New page in an organization (?organization=), optionally below another page (?parent=).
     */
    #[Route('/new', name: 'wiki_new')]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $parent = $this->pages->find($request->query->getInt('parent'));
        if (null !== $parent) {
            $this->denyAccessUnlessGranted(WikiVoter::EDIT, $parent);
            $organization = $parent->getOrganization();
        } else {
            $choices = $this->organizations->findForUser($user, Feature::Wiki);
            $organization = $this->organizations->find($request->query->getInt('organization'));
            $organization = \in_array($organization, $choices, true) ? $organization : ($choices[0] ?? null);
            if (null === $organization) {
                throw $this->createAccessDeniedException();
            }
        }
        $page = new WikiPage($organization);
        $page->setParent($parent)->setStatement($request->query->getBoolean('statement'));

        return $this->handleForm($request, $user, $page);
    }

    #[Route('/{id<\d+>}/edit', name: 'wiki_edit')]
    #[IsGranted(WikiVoter::EDIT, 'page')]
    public function edit(Request $request, WikiPage $page, #[CurrentUser] User $user): Response
    {
        if ($page->isLocked()) {
            $this->addFlash('error', 'wiki.statement.locked');

            return $this->redirectToRoute('wiki_show', ['id' => $page->getId()]);
        }

        return $this->handleForm($request, $user, $page);
    }

    #[Route('/{id<\d+>}/delete', name: 'wiki_delete', methods: ['POST'])]
    #[IsGranted(WikiVoter::DELETE, 'page')]
    #[IsCsrfTokenValid('wiki-delete')]
    public function delete(WikiPage $page): Response
    {
        $parent = $page->getParent();
        $this->em->remove($page);
        $this->em->flush();
        $this->addFlash('success', 'flash.deleted');

        return null === $parent ? $this->redirectToRoute('wiki_index') : $this->redirectToRoute('wiki_show', ['id' => $parent->getId()]);
    }

    #[Route('/{id<\d+>}/revisions', name: 'wiki_revisions')]
    #[IsGranted(WikiVoter::EDIT, 'page')]
    public function revisions(Request $request, WikiPage $page, #[CurrentUser] User $user): Response
    {
        return $this->render('wiki/revisions.html.twig', ['page' => $page, 'revision' => null] + $this->listContext($request, $user, $page));
    }

    #[Route('/revisions/{id<\d+>}', name: 'wiki_revision')]
    public function revision(Request $request, WikiRevision $revision, #[CurrentUser] User $user): Response
    {
        $page = $revision->getPage();
        $this->denyAccessUnlessGranted(WikiVoter::EDIT, $page);

        return $this->render('wiki/revisions.html.twig', ['page' => $page, 'revision' => $revision] + $this->listContext($request, $user, $page));
    }

    /**
     * Makes an old state the current one (as a new revision, nothing is lost).
     */
    #[Route('/revisions/{id<\d+>}/restore', name: 'wiki_revision_restore', methods: ['POST'])]
    #[IsCsrfTokenValid('wiki-restore')]
    public function restore(WikiRevision $revision, #[CurrentUser] User $user): Response
    {
        $page = $revision->getPage();
        $this->denyAccessUnlessGranted(WikiVoter::EDIT, $page);
        if ($page->isLocked()) {
            $this->addFlash('error', 'wiki.statement.locked');

            return $this->redirectToRoute('wiki_show', ['id' => $page->getId()]);
        }
        $page->setTitle($revision->getTitle())->setBody($revision->getBody());
        $this->em->persist($page->record($user));
        $this->em->flush();
        $this->addFlash('success', 'wiki.restored');

        return $this->redirectToRoute('wiki_show', ['id' => $page->getId()]);
    }

    private function handleForm(Request $request, User $user, WikiPage $page): Response
    {
        $isNew = null === $page->getId();
        $before = [$page->getTitle(), $page->getBody()];
        $parents = array_values(array_filter($this->tree($this->pages->findVisibleFor($user), $page->getOrganization()), static fn (WikiPage $p): bool => !$page->contains($p)));
        $form = $this->createForm(WikiPageFormType::class, $page, ['pages' => $parents]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($isNew) {
                $this->em->persist($page);
            }
            // a revision only when the content changed (moving a page is not a new version)
            if ($isNew || $before !== [$page->getTitle(), $page->getBody()]) {
                $openedWith = $request->getPayload()->has('revision_base') ? $request->getPayload()->getInt('revision_base') : null;
                $this->em->persist($page->recordEdit($user, $openedWith));
            }
            $this->em->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('wiki_show', ['id' => $page->getId()]);
        }

        return $this->render('wiki/form.html.twig', [
            'form' => $form,
            'page' => $page,
            'is_new' => $isNew,
        ] + $this->listContext($request, $user, $isNew ? null : $page));
    }

    /**
     * Sorts the comments of a statement to its paragraphs: by the remembered beginning of the paragraph (the text may have
     * changed since; else the most similar paragraph), else to the text as a whole – with the quote shown, so nothing gets lost.
     *
     * @param list<Comment> $comments
     *
     * @return array{paragraphs: list<string>, paragraph_comments: array<int, list<Comment>>, general_comments: list<Comment>}
     */
    private function assignComments(WikiPage $page, array $comments): array
    {
        $paragraphs = $page->getParagraphs();
        $quotes = array_map(Comment::quoteOf(...), $paragraphs);
        $byParagraph = [];
        $general = [];
        foreach ($comments as $comment) {
            $quote = $comment->getQuote();
            $index = null === $quote ? false : array_search($quote, $quotes, true);
            if (false === $index && null !== $quote) {
                // a paragraph that was only reworded keeps its comments: the most similar one, if close enough
                $best = 60.0;
                foreach ($quotes as $i => $candidate) {
                    similar_text($quote, $candidate, $percent);
                    if ($percent > $best) {
                        [$best, $index] = [$percent, $i];
                    }
                }
            }
            if (\is_int($index)) {
                $byParagraph[$index][] = $comment;
            } else {
                $general[] = $comment;
            }
        }

        return ['paragraphs' => $paragraphs, 'paragraph_comments' => $byParagraph, 'general_comments' => $general];
    }

    /**
     * Pages of one organization in tree order (parents before their children).
     *
     * @param list<WikiPage> $pages
     *
     * @return list<WikiPage>
     */
    private function tree(array $pages, Organization $organization): array
    {
        $all = array_filter($pages, static fn (WikiPage $p): bool => $p->getOrganization() === $organization);
        $sorted = [];
        $walk = static function (?WikiPage $parent) use (&$walk, &$sorted, $all): void {
            foreach ($all as $p) {
                if ($p->getParent() === $parent) {
                    $sorted[] = $p;
                    $walk($p);
                }
            }
        };
        $walk(null);

        return $sorted;
    }

    /**
     * Middle column: page tree per organization, or hits of the search.
     *
     * @return array<string, mixed>
     */
    private function listContext(Request $request, User $user, ?WikiPage $current = null): array
    {
        $query = trim($request->query->getString('q'));
        $organizations = $this->organizations->findForUser($user, Feature::Wiki);
        $pages = $this->pages->findVisibleFor($user);

        return [
            'q' => $query,
            'hits' => '' === $query ? null : $this->pages->findVisibleFor($user, $query),
            'trees' => array_map(fn (Organization $o): array => ['organization' => $o, 'pages' => $this->tree($pages, $o)], $organizations),
            'current' => $current,
        ];
    }
}
