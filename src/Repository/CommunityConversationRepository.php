<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CommunityConversation;
use App\Entity\CommunityConversationMember;
use App\Entity\CommunityMember;
use App\Entity\CommunityMessage;
use App\Entity\Organization;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Private conversations of the forum. Every query goes through the participation of a forum profile –
 * there is no way to list conversations of others (also not for the moderation).
 *
 * @extends ServiceEntityRepository<CommunityConversation>
 */
class CommunityConversationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CommunityConversation::class);
    }

    /**
     * Own participations in conversations not left, newest message first.
     *
     * @return list<CommunityConversationMember>
     */
    public function forMember(CommunityMember $member): array
    {
        /** @var list<CommunityConversationMember> $rows */
        $rows = $this->getEntityManager()->createQuery(
            'SELECT p, c FROM App\Entity\CommunityConversationMember p JOIN p.conversation c
             WHERE p.member = :member AND p.leftAt IS NULL ORDER BY c.lastMessageAt DESC',
        )->setParameter('member', $member)->getResult();

        return $rows;
    }

    /** Conversations with messages not read yet (badge in the forum header). */
    public function countUnread(CommunityMember $member): int
    {
        return (int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(p.id) FROM App\Entity\CommunityConversationMember p
             WHERE p.member = :member AND p.leftAt IS NULL AND p.unreadSince IS NOT NULL',
        )->setParameter('member', $member)->getSingleScalarResult();
    }

    /** The conversation, if the profile takes part (also after leaving: it may still open it from a link). */
    public function findFor(int $id, CommunityMember $member): ?CommunityConversationMember
    {
        /** @var CommunityConversationMember|null $participant */
        $participant = $this->getEntityManager()->createQuery(
            'SELECT p, c FROM App\Entity\CommunityConversationMember p JOIN p.conversation c WHERE c.id = :id AND p.member = :member',
        )->setParameter('id', $id)->setParameter('member', $member)->getOneOrNullResult();

        return $participant;
    }

    /**
     * @return list<CommunityMessage>
     */
    public function messages(CommunityConversation $conversation): array
    {
        /** @var list<CommunityMessage> $messages */
        $messages = $this->getEntityManager()->createQuery(
            'SELECT m, a FROM App\Entity\CommunityMessage m LEFT JOIN m.author a WHERE m.conversation = :conversation ORDER BY m.createdAt ASC, m.id ASC',
        )->setParameter('conversation', $conversation)->getResult();

        return $messages;
    }

    /**
     * Latest message per conversation (preview in the list).
     *
     * @param list<CommunityConversationMember> $participations
     *
     * @return array<int, CommunityMessage> by conversation id
     */
    public function lastMessages(array $participations): array
    {
        if ([] === $participations) {
            return [];
        }
        /** @var list<CommunityMessage> $messages */
        $messages = $this->getEntityManager()->createQuery(
            'SELECT m, a FROM App\Entity\CommunityMessage m LEFT JOIN m.author a
             WHERE m.id IN (SELECT MAX(m2.id) FROM App\Entity\CommunityMessage m2 WHERE m2.conversation IN (:conversations) GROUP BY m2.conversation)',
        )->setParameter('conversations', array_map(static fn (CommunityConversationMember $p): CommunityConversation => $p->getConversation(), $participations))->getResult();
        $list = [];
        foreach ($messages as $message) {
            $list[(int) $message->getConversation()->getId()] = $message;
        }

        return $list;
    }

    /**
     * Reported messages the moderation has not looked at yet.
     *
     * @return list<CommunityMessage>
     */
    public function reported(Organization $organization): array
    {
        /** @var list<CommunityMessage> $messages */
        $messages = $this->getEntityManager()->createQuery(
            'SELECT m, a, c FROM App\Entity\CommunityMessage m JOIN m.conversation c LEFT JOIN m.author a
             WHERE c.organization = :organization AND m.reportedAt IS NOT NULL AND m.reviewedAt IS NULL ORDER BY m.reportedAt ASC',
        )->setParameter('organization', $organization)->getResult();

        return $messages;
    }

    public function countReported(Organization $organization): int
    {
        return (int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(m.id) FROM App\Entity\CommunityMessage m JOIN m.conversation c
             WHERE c.organization = :organization AND m.reportedAt IS NOT NULL AND m.reviewedAt IS NULL',
        )->setParameter('organization', $organization)->getSingleScalarResult();
    }

    /** Reported message of the forum, for the moderation */
    public function findReported(Organization $organization, int $id): ?CommunityMessage
    {
        /** @var CommunityMessage|null $message */
        $message = $this->getEntityManager()->createQuery(
            'SELECT m FROM App\Entity\CommunityMessage m JOIN m.conversation c WHERE m.id = :id AND c.organization = :organization AND m.reportedAt IS NOT NULL',
        )->setParameter('id', $id)->setParameter('organization', $organization)->getOneOrNullResult();

        return $message;
    }

    /** Conversations nobody takes part in anymore are deleted with their messages (open reports keep them). */
    public function removeIfAbandoned(CommunityConversation $conversation): bool
    {
        $reported = (int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(m.id) FROM App\Entity\CommunityMessage m WHERE m.conversation = :conversation AND m.reportedAt IS NOT NULL AND m.reviewedAt IS NULL',
        )->setParameter('conversation', $conversation)->getSingleScalarResult();
        if ([] !== $conversation->getActiveParticipants() || $reported > 0) {
            return false;
        }
        $this->getEntityManager()->remove($conversation);

        return true;
    }
}
