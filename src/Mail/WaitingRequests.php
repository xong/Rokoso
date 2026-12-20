<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\Membership;
use App\Entity\Message;
use App\Entity\MessageEvent;
use App\Entity\User;
use App\Enum\MessageEventType;
use App\Enum\MessageFolder;
use App\Enum\MessageType;
use App\Enum\NotificationType;
use App\Enum\OrganizationRole;
use App\Notification\NotificationCenter;
use App\Repository\MessageRepository;
use App\Security\Voter\MessageVoter;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Requests that wait too long: contact form requests and assigned emails in the inbox that are neither done nor
 * answered after three days. Admins see requests without anyone responsible, assignees their own (Heute,
 * one notification per message and person).
 */
final readonly class WaitingRequests
{
    public const int DAYS = 3;
    /** Older messages are no longer brought up. */
    private const int MAX_DAYS = 30;

    public function __construct(
        private MessageRepository $messages,
        private NotificationCenter $center,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * Waiting requests the user should look at, oldest first.
     *
     * @return list<array{message: Message, unassigned: bool, days: int}>
     */
    public function for(User $user, \DateTimeImmutable $now, int $limit = 10): array
    {
        $qb = $this->waiting($this->messages->visibleQuery($user), $now)
            ->andWhere('(m.messageIdHeader LIKE :public AND EXISTS (SELECT 1 FROM '.Membership::class.' am WHERE am.organization = m.organization AND am.user = :viewer AND am.role = :admin AND '.Membership::fullDql('am').'))'
                .' OR :viewer MEMBER OF m.assignees')
            ->setParameter('admin', OrganizationRole::Admin->value)
            ->setMaxResults($limit);

        /** @var list<Message> $found */
        $found = $qb->getQuery()->getResult();

        return array_map(static fn (Message $m): array => [
            'message' => $m,
            'unassigned' => $m->getAssignees()->isEmpty(),
            'days' => (int) $m->getDate()->diff($now)->days,
        ], $found);
    }

    /**
     * Once per message and person: assignees, or the admins while nobody is responsible.
     */
    public function remind(\DateTimeImmutable $now): int
    {
        /** @var list<Message> $found */
        $found = $this->waiting($this->messages->createQueryBuilder('m'), $now)
            ->andWhere('m.messageIdHeader LIKE :public OR SIZE(m.assignees) > 0')
            ->getQuery()->getResult();
        $sent = 0;
        foreach ($found as $message) {
            $organization = $message->getOrganization();
            if (null === $organization) {
                continue;
            }
            $recipients = $message->getAssignees()->isEmpty() ? $organization->getAdmins() : $message->getAssignees()->toArray();
            $sent += \count($this->center->notify($recipients, NotificationType::Waiting, $message->getSubject(),
                $this->urls->generate('mail_show', ['folder' => 'all', 'id' => $message->getId()]), null,
                [MessageVoter::VIEW, $message], 'waiting:'.$message->getId()));
        }

        return $sent;
    }

    /** Inbox emails between three and thirty days old, not done, not answered. */
    private function waiting(QueryBuilder $qb, \DateTimeImmutable $now): QueryBuilder
    {
        return $qb
            ->andWhere('m.type = :email AND m.folder = :inbox')
            ->andWhere('m.doneAt IS NULL AND m.spamAt IS NULL AND m.trashedAt IS NULL')
            ->andWhere('m.date < :waitingSince AND m.date > :oldest')
            ->andWhere('NOT EXISTS (SELECT 1 FROM '.MessageEvent::class.' re WHERE re.message = m AND re.type = :replied)')
            ->andWhere('m.threadKey IS NULL OR NOT EXISTS (SELECT 1 FROM '.Message::class.' sm WHERE sm.mailAccount = m.mailAccount AND sm.folder = :sent AND sm.threadKey = m.threadKey AND sm.date > m.date)')
            ->setParameter('email', MessageType::Email->value)
            ->setParameter('inbox', MessageFolder::Inbox->value)
            ->setParameter('sent', MessageFolder::Sent->value)
            ->setParameter('replied', MessageEventType::Replied->value)
            ->setParameter('public', Message::PUBLIC_ID_PREFIX.'%')
            ->setParameter('waitingSince', $now->modify('-'.self::DAYS.' days'))
            ->setParameter('oldest', $now->modify('-'.self::MAX_DAYS.' days'))
            ->orderBy('m.date', \SortDirection::Ascending);
    }
}
