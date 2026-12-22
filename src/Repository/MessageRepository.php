<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Attachment;
use App\Entity\MailAccount;
use App\Entity\Membership;
use App\Entity\Message;
use App\Entity\MessageRead;
use App\Entity\MessageUserState;
use App\Entity\Organization;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\Feature;
use App\Enum\MessageFolder;
use App\Enum\MessageType;
use App\Mail\DeliveryReport;
use App\Mail\MessageFilter;
use App\Service\Features;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Message>
 */
class MessageRepository extends ServiceEntityRepository
{
    public const int PAGE_SIZE = 50;

    public function __construct(ManagerRegistry $registry, private readonly Features $features)
    {
        parent::__construct($registry, Message::class);
    }

    /**
     * Messages the user may see:
     * - everything belonging to one of the user's organizations (account mails, messages to the org or its projects)
     * - internal messages the user wrote or received personally
     * - internal messages to the user's personal projects
     * – without e-mails of organizations that switched mail off.
     */
    public function visibleQuery(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('m')
            ->andWhere('(m.organization IS NOT NULL AND EXISTS (SELECT 1 FROM '.Membership::class.' vm WHERE vm.organization = m.organization AND vm.user = :viewer AND '.Membership::fullDql('vm').'))'
                .' OR m.author = :viewer'
                .' OR :viewer MEMBER OF m.recipientUsers'
                .' OR (m.organization IS NULL AND EXISTS (SELECT 1 FROM '.Project::class.' vp WHERE vp MEMBER OF m.projects AND vp.createdBy = :viewer))')
            ->andWhere(\sprintf("m.type <> '%s' OR %s", MessageType::Email->value, $this->features->dql('IDENTITY(m.organization)', Feature::Mail)))
            ->andWhere($this->features->agentDql('IDENTITY(m.organization)'))
            ->setParameter('viewer', $user);
    }

    /**
     * Visible messages from or to one of the addresses (contact history), newest first.
     *
     * @param list<string> $addresses
     *
     * @return list<Message>
     */
    public function findForAddresses(User $user, array $addresses, int $limit = 30): array
    {
        if ([] === $addresses) {
            return [];
        }
        $qb = $this->visibleQuery($user)
            ->andWhere('m.trashedAt IS NULL')
            ->andWhere('m.spamAt IS NULL')
            ->orderBy('m.date', \SortDirection::Descending)
            ->setMaxResults($limit);
        $or = $qb->expr()->orX('m.fromAddress IN (:addresses)');
        foreach ($addresses as $i => $address) {
            $or->add('m.toRecipients LIKE :a'.$i.' OR m.ccRecipients LIKE :a'.$i);
            $qb->setParameter('a'.$i, '%"'.addcslashes($address, '%_\\').'"%');
        }

        /* @var list<Message> */
        return $qb->andWhere($or)->setParameter('addresses', $addresses)->getQuery()->getResult();
    }

    public function isVisibleTo(Message $message, User $user): bool
    {
        return null !== $this->visibleQuery($user)
            ->select('m.id')
            ->andWhere('m = :message')
            ->setParameter('message', $message)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<Message>
     */
    public function findForList(User $user, MessageFilter $filter): array
    {
        $qb = $this->visibleQuery($user)
            ->addSelect('a')
            ->leftJoin('m.mailAccount', 'a')
            ->orderBy('m.date', \SortDirection::Descending)
            ->setFirstResult(($filter->page - 1) * self::PAGE_SIZE)
            ->setMaxResults(self::PAGE_SIZE + 1);

        if ('spam' !== $filter->folder && 'trash' !== $filter->folder) {
            $qb->andWhere('m.spamAt IS NULL');
        }
        match ($filter->searchesAllFolders() ? 'all' : $filter->folder) {
            'trash' => $qb->andWhere('m.trashedAt IS NOT NULL'),
            'spam' => $qb->andWhere('m.trashedAt IS NULL')->andWhere('m.spamAt IS NOT NULL'),
            'all' => $qb->andWhere('m.trashedAt IS NULL'),
            'sent' => $qb->andWhere('m.trashedAt IS NULL')
                ->andWhere('m.folder = :sent OR (m.type = :internal AND m.author = :viewer)')
                ->setParameter('sent', MessageFolder::Sent->value)
                ->setParameter('internal', MessageType::Internal->value),
            // done for everyone or for me (Entscheidung 84)
            'done' => $qb->leftJoin(MessageUserState::class, 'us', 'ON', 'us.message = m AND us.user = :viewer')
                ->andWhere('m.trashedAt IS NULL')
                ->andWhere('m.doneAt IS NOT NULL OR us.doneAt IS NOT NULL')
                ->addSelect('COALESCE(us.doneAt, m.doneAt) AS HIDDEN doneSort'),
            // Wiedervorlage is personal
            'snoozed' => $qb->innerJoin(MessageUserState::class, 'us', 'ON', 'us.message = m AND us.user = :viewer')
                ->andWhere('m.trashedAt IS NULL')
                ->andWhere('m.doneAt IS NULL')
                ->andWhere('us.snoozedUntil > :now')
                ->setParameter('now', new \DateTimeImmutable()),
            default => $this->applyInbox($qb),
        };
        if ('snoozed' === $filter->folder) {
            $qb->orderBy('us.snoozedUntil', \SortDirection::Ascending);
        } elseif ('done' === $filter->folder) {
            $qb->orderBy('doneSort', \SortDirection::Descending);
        }

        match ($filter->show) {
            'unassigned' => $qb->andWhere('m.assignees IS EMPTY'),
            'mine' => $qb->andWhere(':viewer MEMBER OF m.assignees'),
            'unread' => $qb->andWhere('NOT EXISTS (SELECT 1 FROM '.MessageRead::class.' ur WHERE ur.message = m AND ur.user = :viewer)'),
            'internal' => $qb->andWhere('m.type = :internalOnly')->setParameter('internalOnly', MessageType::Internal->value),
            'undelivered' => $qb->andWhere('m.deliveryProblems IS NOT NULL'),
            default => null,
        };

        if (null !== $filter->project) {
            $qb->andWhere(':project MEMBER OF m.projects')->setParameter('project', $filter->project);
        }
        if (null !== $filter->account) {
            $qb->andWhere('m.mailAccount = :account')->setParameter('account', $filter->account);
        }
        $this->applySearch($qb, $filter->terms());

        /** @var list<Message> $messages */
        $messages = $qb->getQuery()->getResult();
        $this->loadProjects($messages);

        return $messages;
    }

    /**
     * Loads the projects of all messages in one query (badges in lists; a fetch join would break the paging).
     *
     * @param list<Message> $messages
     */
    private function loadProjects(array $messages): void
    {
        if ([] !== $messages) {
            $this->createQueryBuilder('m')
                ->select('m', 'p')
                ->leftJoin('m.projects', 'p')
                ->andWhere('m IN (:messages)')
                ->setParameter('messages', $messages)
                ->getQuery()
                ->getResult();
        }
    }

    /**
     * IDs of the given messages the user has read.
     *
     * @param list<Message> $messages
     *
     * @return array<int, true>
     */
    public function readIds(User $user, array $messages): array
    {
        if ([] === $messages) {
            return [];
        }
        /** @var list<array{id: int}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(r.message) AS id')
            ->from(MessageRead::class, 'r')
            ->andWhere('r.user = :user')
            ->andWhere('r.message IN (:messages)')
            ->setParameter('user', $user)
            ->setParameter('messages', $messages)
            ->getQuery()
            ->getArrayResult();

        return array_fill_keys(array_map(static fn (array $r): int => (int) $r['id'], $rows), true);
    }

    /**
     * Personal status (done for me, Wiedervorlage) of the given messages, by message ID.
     *
     * @param list<Message> $messages
     *
     * @return array<int, MessageUserState>
     */
    public function userStates(User $user, array $messages): array
    {
        if ([] === $messages) {
            return [];
        }
        /** @var list<MessageUserState> $states */
        $states = $this->getEntityManager()->getRepository(MessageUserState::class)->findBy(['user' => $user, 'message' => $messages]);
        $byId = [];
        foreach ($states as $state) {
            $byId[(int) $state->getMessage()->getId()] = $state;
        }

        return $byId;
    }

    public function userState(User $user, Message $message): ?MessageUserState
    {
        return $this->userStates($user, [$message])[(int) $message->getId()] ?? null;
    }

    public function countUnreadInbox(User $user): int
    {
        $qb = $this->visibleQuery($user)
            ->select('COUNT(m.id)')
            ->andWhere('NOT EXISTS (SELECT 1 FROM '.MessageRead::class.' ur WHERE ur.message = m AND ur.user = :viewer)')
        ;
        $qb = $this->applyInbox($qb);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Emails that arrived in the user's inboxes since a point in time, newest first (daily summary);
     * like the inbox without spam, trash, done and snoozed mails.
     *
     * @return array{messages: list<Message>, total: int}
     */
    public function findForDigest(User $user, \DateTimeImmutable $since, int $limit = 50): array
    {
        $qb = $this->applyInbox($this->visibleQuery($user))
            ->andWhere('m.type = :email')
            ->andWhere('m.createdAt > :since')
            ->setParameter('since', $since);
        $total = (int) (clone $qb)->select('COUNT(m.id)')->getQuery()->getSingleScalarResult();
        if (0 === $total) {
            return ['messages' => [], 'total' => 0];
        }

        /** @var list<Message> $messages */
        $messages = $qb->addSelect('a')
            ->leftJoin('m.mailAccount', 'a')
            ->orderBy('m.date', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()->getResult();

        return ['messages' => $messages, 'total' => $total];
    }

    public function countSpam(User $user): int
    {
        return (int) $this->visibleQuery($user)
            ->select('COUNT(m.id)')
            ->andWhere('m.trashedAt IS NULL')
            ->andWhere('m.spamAt IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Visible, not yet flagged messages of an organization from this address or domain ("@example.org").
     *
     * @return list<Message>
     */
    public function findFromSender(User $user, Organization $organization, string $address): array
    {
        $qb = $this->visibleQuery($user)
            ->andWhere('m.organization = :org')
            ->andWhere('m.type = :email')
            ->andWhere('m.spamAt IS NULL')
            ->setParameter('org', $organization)
            ->setParameter('email', MessageType::Email->value);
        if (str_starts_with($address, '@')) {
            $qb->andWhere('m.fromAddress LIKE :address')->setParameter('address', '%'.addcslashes($address, '%_\\'));
        } else {
            $qb->andWhere('m.fromAddress = :address')->setParameter('address', $address);
        }

        /* @var list<Message> */
        return $qb->getQuery()->getResult();
    }

    /**
     * Inbox = everything open: not trashed, not spam, not done (for everyone or for the viewer), not snoozed by the viewer,
     * not written by the viewer. The project does not matter (Entscheidung 39, 84).
     */
    /**
     * Every term has to appear somewhere: subject, sender, recipients, whole text, an attachment name or its text.
     *
     * @param list<string> $terms
     */
    private function applySearch(QueryBuilder $qb, array $terms): void
    {
        foreach ($terms as $i => $term) {
            $fields = ['m.subject', 'm.fromName', 'm.fromAddress', 'm.toRecipients', 'm.ccRecipients', 'm.textBody', 'm.htmlBody'];
            $conditions = array_map(static fn (string $field): string => $field.' LIKE :q'.$i, $fields);
            $conditions[] = 'EXISTS (SELECT 1 FROM '.Attachment::class.' att'.$i.' WHERE att'.$i.'.message = m AND (att'.$i.'.filename LIKE :q'.$i.' OR att'.$i.'.textContent LIKE :q'.$i.'))';
            $qb->setParameter('q'.$i, '%'.addcslashes($term, '%_\\').'%');
            // recipients are stored as JSON with escaped umlauts (ü = ü)
            $json = substr(json_encode($term, \JSON_THROW_ON_ERROR), 1, -1);
            if ($json !== $term) {
                $conditions[] = 'm.toRecipients LIKE :j'.$i;
                $conditions[] = 'm.ccRecipients LIKE :j'.$i;
                $qb->setParameter('j'.$i, '%'.addcslashes($json, '%_\\').'%');
            }
            $qb->andWhere(implode(' OR ', $conditions));
        }
    }

    private function applyInbox(QueryBuilder $qb): QueryBuilder
    {
        return $qb->andWhere('m.trashedAt IS NULL')
            ->andWhere('m.spamAt IS NULL')
            ->andWhere('m.folder = :inbox')
            ->andWhere('m.doneAt IS NULL')
            ->andWhere('NOT EXISTS (SELECT 1 FROM '.MessageUserState::class.' us0 WHERE us0.message = m AND us0.user = :viewer AND (us0.doneAt IS NOT NULL OR us0.snoozedUntil > :now))')
            ->andWhere('m.type = :email OR m.author IS NULL OR m.author != :viewer')
            ->setParameter('inbox', MessageFolder::Inbox->value)
            ->setParameter('email', MessageType::Email->value)
            ->setParameter('now', new \DateTimeImmutable());
    }

    /**
     * Visible messages of the same conversation, oldest first.
     *
     * @return list<Message>
     */
    public function findThread(Message $message, User $user): array
    {
        if (null === $message->getThreadKey()) {
            return [$message];
        }

        /* @var list<Message> */
        return $this->visibleQuery($user)
            ->andWhere('m.threadKey = :key')
            ->andWhere('(m.trashedAt IS NULL AND m.spamAt IS NULL) OR m = :self')
            ->setParameter('key', $message->getThreadKey())
            ->setParameter('self', $message)
            ->orderBy('m.date', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Thread key of an already stored message with this Message-ID (same organization).
     */
    public function findThreadKey(?Organization $organization, string $messageIdHeader): ?string
    {
        $qb = $this->createQueryBuilder('m')
            ->select('m.threadKey')
            ->andWhere('m.messageIdHeader = :mid')
            ->andWhere('m.threadKey IS NOT NULL')
            ->setParameter('mid', $messageIdHeader)
            ->setMaxResults(1);
        if (null !== $organization) {
            $qb->andWhere('m.organization = :org')->setParameter('org', $organization);
        }
        /** @var list<array{threadKey: string}> $rows */
        $rows = $qb->getQuery()->getArrayResult();

        return $rows[0]['threadKey'] ?? null;
    }

    /**
     * The sent mail a delivery report is about: by Message-ID, or – as some providers replace it – by recipient and
     * subject among the mails of the last days.
     */
    public function findReported(MailAccount $account, DeliveryReport $report): ?Message
    {
        $sent = ['mailAccount' => $account, 'folder' => MessageFolder::Sent];
        if (null !== $report->originalMessageId) {
            // the emails of a circular letter are numbered: "<id>.<number>@<domain>"
            $ids = [$report->originalMessageId, (string) preg_replace('/\.\d+@/', '@', $report->originalMessageId, 1)];
            $message = $this->findOneBy($sent + ['messageIdHeader' => $ids]);
            if (null !== $message) {
                return $message;
            }
        }
        if (null === $report->originalSubject) {
            return null;
        }
        $addresses = array_column($report->recipients, 'address');
        foreach ($this->findBy($sent + ['subject' => $report->originalSubject], ['date' => 'DESC'], 20) as $message) {
            $recipients = array_column([...$message->getToRecipients(), ...$message->getCcRecipients()], 'address');
            if ($message->getDate() > new \DateTimeImmutable('-7 days') && [] !== array_intersect($addresses, $recipients)) {
                return $message;
            }
        }

        return null;
    }

    public function existsForAccount(int $accountId, ?string $messageIdHeader, int $uid): bool
    {
        $qb = $this->createQueryBuilder('m')
            ->select('m.id')
            ->andWhere('IDENTITY(m.mailAccount) = :account')
            ->setParameter('account', $accountId)
            ->setMaxResults(1);
        if (null !== $messageIdHeader) {
            $qb->andWhere('m.messageIdHeader = :mid')->setParameter('mid', $messageIdHeader);
        } else {
            $qb->andWhere('m.imapUid = :uid')->setParameter('uid', $uid);
        }

        return [] !== $qb->getQuery()->getResult();
    }
}
