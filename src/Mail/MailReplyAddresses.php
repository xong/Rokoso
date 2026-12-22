<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\CalendarItem;
use App\Entity\CommunityPost;
use App\Entity\Contact;
use App\Entity\ForumTopic;
use App\Entity\MailAccount;
use App\Entity\MailReplyAddress;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\Project;
use App\Entity\StoredFile;
use App\Entity\User;
use App\Entity\WikiPage;
use App\Enum\MailReplyKind;
use App\Repository\MailAccountRepository;
use App\Repository\MailReplyAddressRepository;
use App\Repository\OrganizationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reply addresses of notification mails (Entscheidung 115): "postfach+r<code>@…" of the mailbox of the item's
 * organization that passed the plus-address test and answers by email ({@see MailAccount::isReplyByMail()});
 * the test address "postfach+t<code>@…". Incoming mails to them: {@see MailReplies}.
 */
final readonly class MailReplyAddresses
{
    /** Tag of a reply address: "r" + code */
    public const string REPLY = 'r';
    /** Tag of the test mail: "t" + code */
    public const string TEST = 't';

    public function __construct(
        private EntityManagerInterface $em,
        private MailAccountRepository $accounts,
        private MailReplyAddressRepository $addresses,
        private OrganizationRepository $organizations,
    ) {
    }

    /** The mailbox that receives the answers of an organization, if any. */
    public function accountFor(Organization $organization): ?MailAccount
    {
        foreach ($this->accounts->findBy(['organization' => $organization], ['id' => 'ASC']) as $account) {
            if ($account->isReplyByMail()) {
                return $account;
            }
        }

        return null;
    }

    public function testAddress(MailAccount $account): string
    {
        return $account->plusAddress(self::TEST.$account->startPlusTest());
    }

    /** Reply address for the email of a notification, null when its organization does not answer by email. */
    public function addressForNotification(Notification $notification): ?string
    {
        $kind = $notification->getReplyKind();
        $id = $notification->getReplyId();

        return null === $kind || null === $id ? null : $this->address($notification->getRecipient(), $kind, $id);
    }

    public function address(User $user, MailReplyKind $kind, int $targetId): ?string
    {
        $target = $this->target($kind, $targetId);
        if (null === $target) {
            return null;
        }
        foreach ($this->organizationsOf($target, $user) as $organization) {
            $account = $this->accountFor($organization);
            if (null === $account) {
                continue;
            }
            $address = $this->addresses->findOneBy(['user' => $user, 'kind' => $kind, 'targetId' => $targetId]);
            if (null === $address || $address->getOrganization() !== $organization) {
                if (null !== $address) {
                    $this->em->remove($address);
                    $this->em->flush();
                }
                $address = new MailReplyAddress($user, $organization, $kind, $targetId);
                $this->em->persist($address);
                $this->em->flush();
            }

            return $account->plusAddress(self::REPLY.$address->getCode());
        }

        return null;
    }

    public function target(MailReplyKind $kind, int $id): ?object
    {
        return match ($kind) {
            MailReplyKind::MessageComment, MailReplyKind::DirectMessage => $this->em->find(Message::class, $id),
            MailReplyKind::ProjectComment => $this->em->find(Project::class, $id),
            MailReplyKind::FileComment => $this->em->find(StoredFile::class, $id),
            MailReplyKind::ContactComment => $this->em->find(Contact::class, $id),
            MailReplyKind::WikiComment => $this->em->find(WikiPage::class, $id),
            MailReplyKind::CalendarComment => $this->em->find(CalendarItem::class, $id),
            MailReplyKind::ForumTopic => $this->em->find(ForumTopic::class, $id),
            MailReplyKind::CommunityPost => $this->em->find(CommunityPost::class, $id),
        };
    }

    /**
     * Organizations whose mailbox may receive the answer: the one of the item; for direct messages (which belong to
     * no organization) those the recipient shares with the author.
     *
     * @return list<Organization>
     */
    private function organizationsOf(object $target, User $user): array
    {
        if ($target instanceof Message && $target->isInternal()) {
            $author = $target->getAuthor();

            return array_values(array_filter($this->organizations->findForUser($user),
                static fn (Organization $o): bool => null !== $author && null !== $o->getMembership($author)));
        }
        $organization = match (true) {
            $target instanceof Message => $target->getMailAccount()?->getOrganization() ?? $target->getOrganization(),
            $target instanceof Project, $target instanceof Contact, $target instanceof CalendarItem => $target->getOrganization(),
            $target instanceof StoredFile, $target instanceof WikiPage, $target instanceof ForumTopic => $target->getOrganization(),
            $target instanceof CommunityPost => $target->getTopic()->getOrganization(),
            default => null,
        };

        return null === $organization ? [] : [$organization];
    }
}
