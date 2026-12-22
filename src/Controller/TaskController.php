<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CalendarItem;
use App\Entity\User;
use App\Enum\TaskStatus;
use App\Repository\CalendarItemRepository;
use App\Repository\ProjectRepository;
use App\Security\Voter\CalendarItemVoter;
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
 * Task list and board. Tasks are calendar items of type task (see CalendarItem).
 */
#[Route('/tasks')]
final class TaskController extends AbstractController
{
    #[Route('', name: 'task_index')]
    public function index(Request $request, #[CurrentUser] User $user, CalendarItemRepository $items, ProjectRepository $projects): Response
    {
        $mine = 'all' !== $request->query->getString('scope');
        $board = 'board' === $request->query->getString('view');
        $withDone = $board || $request->query->getBoolean('done');
        $visibleProjects = $projects->findVisibleFor($user);
        $projectId = $request->query->getInt('project') ?: null;
        if (null !== $projectId && [] === array_filter($visibleProjects, static fn ($p): bool => $p->getId() === $projectId)) {
            $projectId = null;
        }

        $tasks = $items->findTasks($user, $mine, $projectId, $withDone);
        $columns = [];
        foreach (TaskStatus::cases() as $status) {
            $columns[$status->value] = ['status' => $status, 'tasks' => []];
        }
        foreach ($tasks as $task) {
            $columns[$task->getStatus()->value]['tasks'][] = $task;
        }

        return $this->render('task/index.html.twig', [
            'tasks' => $tasks,
            'columns' => $columns,
            'mine' => $mine,
            'board' => $board,
            'with_done' => $withDone,
            'projects' => $visibleProjects,
            'project_filter' => $projectId,
        ]);
    }

    #[Route('/{id<\d+>}/status', name: 'task_status', methods: ['POST'])]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    #[IsCsrfTokenValid('task-status')]
    public function status(Request $request, CalendarItem $item, #[CurrentUser] User $user, EntityManagerInterface $em, TranslatorInterface $translator): Response
    {
        $status = TaskStatus::tryFrom($request->getPayload()->getString('status'));
        if (!$item->isTask() || null === $status) {
            throw $this->createNotFoundException();
        }
        $previous = $item->getStatus();
        $item->setStatus($status, $user);
        $em->flush();
        $return = $request->getPayload()->getString('return');
        if ($request->getPayload()->getBoolean('undo') || $previous === $status) {
            $this->addFlash('success', 'task.moved');
        } else {
            // toast with "Rückgängig": a task ticked off by mistake disappears from the list
            $this->addFlash('undo_post', [
                'text' => 'task.moved_to',
                'params' => ['%title%' => $item->getTitle(), '%status%' => $translator->trans($status->label())],
                'url' => $this->generateUrl('task_status', ['id' => $item->getId()]),
                'token' => 'task-status',
                'fields' => ['status' => $previous->value, 'return' => $return, 'undo' => '1'],
            ]);
        }

        return $this->redirect($this->safeReturn($return));
    }

    /**
     * Sets the status of several tasks at once (selection in the list). The undo form sends back each task's
     * previous status as prev[id] (and undo=1).
     */
    #[Route('/bulk', name: 'task_bulk', methods: ['POST'])]
    #[IsCsrfTokenValid('task-bulk')]
    public function bulk(Request $request, #[CurrentUser] User $user, CalendarItemRepository $items, EntityManagerInterface $em, TranslatorInterface $translator): Response
    {
        $payload = $request->getPayload();
        $return = $payload->getString('return');
        $undo = $payload->getBoolean('undo');
        $status = TaskStatus::tryFrom($payload->getString('status'));
        /** @var array<int, TaskStatus> $targets task id => new status */
        $targets = [];
        if ($undo) {
            foreach ($payload->all('prev') as $id => $value) {
                if (null !== $previous = TaskStatus::tryFrom((string) $value)) {
                    $targets[(int) $id] = $previous;
                }
            }
        } elseif (null !== $status) {
            foreach ($payload->all('ids') as $id) {
                $targets[(int) $id] = $status;
            }
        }

        $previous = [];
        foreach (\array_slice($targets, 0, 500, true) as $id => $target) {
            $item = $items->find($id);
            if (null === $item || !$item->isTask() || !$this->isGranted(CalendarItemVoter::EDIT, $item) || $item->getStatus() === $target) {
                continue;
            }
            $previous[$id] = $item->getStatus()->value;
            $item->setStatus($target, $user);
        }
        $em->flush();

        if ([] === $previous) {
            $this->addFlash('info', 'task.bulk.none');
        } elseif ($undo || null === $status) {
            $this->addFlash('success', 'task.moved');
        } else {
            $this->addFlash('undo_post', [
                'text' => 'task.bulk.moved',
                'params' => ['%count%' => \count($previous), '%status%' => $translator->trans($status->label())],
                'url' => $this->generateUrl('task_bulk'),
                'token' => 'task-bulk',
                'fields' => ['return' => $return, 'undo' => '1'] + array_combine(array_map(static fn (int $id): string => 'prev['.$id.']', array_keys($previous)), $previous),
            ]);
        }

        return $this->redirect($this->safeReturn($return));
    }

    private function safeReturn(string $return): string
    {
        return str_starts_with($return, '/') && !str_starts_with($return, '//') ? $return : $this->generateUrl('task_index');
    }
}
