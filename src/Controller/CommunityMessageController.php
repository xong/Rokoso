<?php

declare(strict_types=1);

namespace App\Controller;

use App\Community\CommunityMessages;
use App\Community\Viewer;
use App\Entity\CommunityConversationMember;
use App\Entity\CommunityMember;
use App\Entity\CommunityMessage;
use App\Form\Community\MessageType;
use App\Repository\CommunityMemberRepository;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Private messages between forum profiles of one forum (list, new conversation, conversation, leaving, reporting).
 * Only participants open a conversation; the moderation sees reported messages in its review queue.
 */
#[Route('/p/{slug<[a-z0-9-]+>}/forum/nachrichten')]
final class CommunityMessageController extends AbstractCommunityController
{
    #[Route('', name: 'community_messages', methods: ['GET'])]
    public function index(Request $request, string $slug): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        \assert(null !== $viewer->member);
        $list = $this->conversations->forMember($viewer->member);

        return $this->forum($viewer, 'community/messages/index.html.twig', [
            'participations' => $list,
            'last' => $this->conversations->lastMessages($list),
        ]);
    }

    #[Route('/neu', name: 'community_message_new', methods: ['GET', 'POST'])]
    public function new(Request $request, string $slug, CommunityMessages $messages, CommunityMemberRepository $members): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $me = $viewer->member;
        \assert(null !== $me);
        if (!$messages->canWrite($viewer)) {
            throw $this->createAccessDeniedException();
        }
        $to = $request->query->getString('an');
        $form = $this->createForm(MessageType::class, ['recipients' => '' === $to ? '' : '@'.$to], ['new' => true]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $recipients = $this->recipients($viewer, (string) $form->get('recipients')->getData(), $form, $messages, $members);
            if (null !== $recipients) {
                $conversation = $messages->start($me, $recipients, $form->get('subject')->getData(), (string) $form->get('body')->getData());
                $this->em->flush();

                return $this->redirectToRoute('community_conversation', ['slug' => $slug, 'id' => $conversation->getId()]);
            }
        }

        return $this->forum($viewer, 'community/messages/new.html.twig', ['form' => $form], $form->isSubmitted() ? new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    #[Route('/{id<\d+>}', name: 'community_conversation', methods: ['GET', 'POST'])]
    public function show(Request $request, string $slug, int $id, CommunityMessages $messages): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $participant = $this->participant($viewer, $id);
        $conversation = $participant->getConversation();
        $form = $this->createForm(MessageType::class);
        // somebody else must still be there (left or deleted profiles get nothing anymore)
        $others = array_filter($conversation->getActiveParticipants(), static fn (CommunityConversationMember $p): bool => $p !== $participant);
        $canReply = $viewer->canParticipate() && [] !== $others;
        if ($canReply) {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $messages->reply($conversation, $participant->getMember(), (string) $form->get('body')->getData());
                $this->em->flush();

                return $this->redirectToRoute('community_conversation', ['slug' => $slug, 'id' => $id, '_fragment' => 'ende']);
            }
        }
        // messages from this point on get the line "Neu"; null = nothing new
        $unreadSince = $participant->getUnreadSince();
        $participant->markRead(new \DateTimeImmutable());
        $this->em->flush();

        return $this->forum($viewer, 'community/messages/show.html.twig', [
            'participant' => $participant,
            'conversation' => $conversation,
            'messages' => $this->conversations->messages($conversation),
            'unread_since' => $unreadSince,
            'form' => $canReply ? $form : null,
        ], $form->isSubmitted() ? new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    /** Leaves the conversation: it disappears from the list and sends nothing more; with nobody left it is deleted. */
    #[Route('/{id<\d+>}/verlassen', name: 'community_conversation_leave', methods: ['POST'])]
    public function leave(Request $request, string $slug, int $id): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $this->checkToken($request, 'community-conversation');
        $participant = $this->participant($viewer, $id);
        $participant->leave();
        $this->conversations->removeIfAbandoned($participant->getConversation());
        $this->em->flush();
        $this->addFlash('success', 'community.messages.left');

        return $this->redirectToRoute('community_messages', ['slug' => $slug]);
    }

    /** Shows one message to the forum moderation (review queue); the rest of the conversation stays private. */
    #[Route('/nachricht/{id<\d+>}/melden', name: 'community_message_report', methods: ['POST'])]
    public function report(Request $request, string $slug, int $id): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $this->checkToken($request, 'community-conversation');
        $me = $viewer->member;
        \assert(null !== $me);
        $message = $this->em->getRepository(CommunityMessage::class)->find($id);
        if (null === $message || null === $this->conversations->findFor((int) $message->getConversation()->getId(), $me)
            || $message->isDeleted() || $message->getAuthor()?->getId() === $me->getId()) {
            throw $this->createNotFoundException();
        }
        $message->report($me, $request->getPayload()->getString('reason'));
        $this->em->flush();
        $this->addFlash('success', 'community.messages.reported');

        return $this->redirectToRoute('community_conversation', ['slug' => $slug, 'id' => $message->getConversation()->getId()]);
    }

    private function participant(Viewer $viewer, int $id): CommunityConversationMember
    {
        \assert(null !== $viewer->member);
        $participant = $this->conversations->findFor($id, $viewer->member);
        if (null === $participant || $participant->getConversation()->getOrganization() !== $viewer->getOrganization()) {
            throw $this->createNotFoundException();
        }

        return $participant;
    }

    /**
     * Recipients from "@anna, bert": each must exist and accept messages from me; errors go to the form.
     *
     * @param FormInterface<mixed> $form
     *
     * @return list<CommunityMember>|null
     */
    private function recipients(Viewer $viewer, string $input, FormInterface $form, CommunityMessages $messages, CommunityMemberRepository $members): ?array
    {
        $me = $viewer->member;
        \assert(null !== $me);
        $names = array_values(array_unique(array_filter(array_map(
            static fn (string $name): string => mb_strtolower(ltrim(trim($name), '@')),
            preg_split('/[\s,;]+/', $input) ?: [],
        ))));
        if (\count($names) > CommunityMessages::MAX_RECIPIENTS) {
            $form->get('recipients')->addError(new FormError($this->translator->trans('community.messages.refused.too_many', ['%max%' => CommunityMessages::MAX_RECIPIENTS])));

            return null;
        }
        $found = [];
        foreach ($members->findByUsernames($viewer->getOrganization(), $names) as $member) {
            $found[$member->getUsername()] = $member;
        }
        $recipients = [];
        foreach ($names as $name) {
            $member = $found[$name] ?? null;
            $refusal = null === $member ? 'community.messages.refused.unknown' : $messages->refusal($me, $member);
            if (null !== $refusal) {
                $form->get('recipients')->addError(new FormError($this->translator->trans($refusal, ['%name%' => '@'.$name])));

                return null;
            }
            \assert(null !== $member);
            $recipients[] = $member;
        }

        return [] === $recipients ? null : $recipients;
    }
}
