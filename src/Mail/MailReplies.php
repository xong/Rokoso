<?php

declare(strict_types=1);

namespace App\Mail;

use App\Community\CommunityContext;
use App\Community\CommunityPosting;
use App\Entity\CalendarItem;
use App\Entity\Comment;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\Contact;
use App\Entity\ForumPost;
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
use App\Enum\MessageType;
use App\Notification\ActivityNotifier;
use App\Repository\MailReplyAddressRepository;
use App\Repository\MembershipRepository;
use App\Repository\PublicSettingsRepository;
use App\Security\Voter\CalendarItemVoter;
use App\Security\Voter\ContactVoter;
use App\Security\Voter\FolderVoter;
use App\Security\Voter\ForumVoter;
use App\Security\Voter\MessageVoter;
use App\Security\Voter\ProjectVoter;
use App\Security\Voter\WikiVoter;
use App\Service\SystemMailer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Answering notifications by email (Entscheidung 115). A notification mail gets "Reply-To: postfach+r<code>@…",
 * an address of the organization's mailbox that has passed the plus-address test ({@see MailAccount::isReplyByMail()}).
 * When the mailbox is fetched, {@see intercept()} takes such mails (and the test mail) out of the normal import:
 * the text above the quote becomes a comment, forum reply or answer to the direct message – with the rights of the
 * person the address belongs to, and only from that person's address.
 */
final readonly class MailReplies
{
    public function __construct(
        private EntityManagerInterface $em,
        private MailReplyAddresses $targets,
        private MailReplyAddressRepository $addresses,
        private MembershipRepository $memberships,
        private PublicSettingsRepository $publicSettings,
        private CommunityContext $community,
        private CommunityPosting $posting,
        private ActivityNotifier $notifier,
        private Security $security,
        private SystemMailer $mailer,
        private UrlGeneratorInterface $urls,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Handles a fetched mail sent to a tagged address of the mailbox: the test mail and answers.
     *
     * @return bool true when the mail was consumed and must not be imported
     */
    public function intercept(MailAccount $account, ParsedMessage $parsed): bool
    {
        foreach ([...$parsed->to, ...$parsed->cc] as $recipient) {
            $tag = $account->tagOf($recipient['address']);
            if (null === $tag) {
                continue;
            }
            if (str_starts_with($tag, MailReplyAddresses::TEST) && $account->verifyPlus(substr($tag, \strlen(MailReplyAddresses::TEST)))) {
                $this->em->flush();

                return true;
            }
            if (str_starts_with($tag, MailReplyAddresses::REPLY) && $parsed->autoReply) {
                // out of office notes to reply addresses: nobody needs them, neither in Rokoso nor in the mailbox
                return true;
            }
            if (str_starts_with($tag, MailReplyAddresses::REPLY) && !$parsed->spamFlagged) {
                $address = $this->addresses->findOneBy(['code' => substr($tag, \strlen(MailReplyAddresses::REPLY))]);
                if (null !== $address && $address->getOrganization() === $account->getOrganization()
                    && mb_strtolower($address->getUser()->getEmail()) === $parsed->fromAddress) {
                    return $this->answer($address, $parsed);
                }
            }
        }

        return false;
    }

    /**
     * The answer from the person the address belongs to: posted, or the person learns why not. Never imported into
     * the mailbox, because the item may be hidden from people who read the mailbox (e.g. a direct message).
     */
    private function answer(MailReplyAddress $address, ParsedMessage $parsed): bool
    {
        $user = $address->getUser();
        $text = ReplyText::extract($parsed->text ?? ReplyText::fromHtml((string) $parsed->html));
        $target = $this->targets->target($address->getKind(), $address->getTargetId());
        $url = null;
        try {
            if ('' !== $text && null !== $target && $user->isActive()) {
                $url = $this->post($address->getKind(), $target, $user, $text);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Answer by email {code} failed: {error}', ['code' => $address->getCode(), 'error' => $e->getMessage()]);
        }
        if (null !== $url) {
            $address->markUsed();
            $this->em->flush();
            $this->logger->info('Answer by email posted for {kind} {id}', ['kind' => $address->getKind()->value, 'id' => $address->getTargetId()]);

            return true;
        }
        if ($user->isActive()) {
            try {
                $this->mailer->send($user->getEmail(), 'mail_reply.failed.subject', 'mail_reply_failed', [
                    'subject_params' => ['%subject%' => $parsed->subject],
                    'empty' => '' === $text,
                    'url' => $this->urls->generate('notification_index', [], UrlGeneratorInterface::ABSOLUTE_URL),
                ], $user->getName());
            } catch (\Throwable $e) {
                $this->logger->error('Could not tell {user} that an answer by email failed: {error}', ['user' => $user->getId(), 'error' => $e->getMessage()]);
            }
        }

        return true;
    }

    /**
     * Posts the text with the rights of the person, like the form on the page would.
     *
     * @return string|null where it was posted, null when the person may not (any more)
     */
    private function post(MailReplyKind $kind, object $target, User $user, string $text): ?string
    {
        $can = fn (string $attribute, mixed $subject): bool => $this->security->isGrantedForUser($user, $attribute, $subject);
        $comment = match (true) {
            $target instanceof Message && MailReplyKind::MessageComment === $kind && $can(MessageVoter::VIEW, $target) => Comment::onMessage($target, $user),
            $target instanceof Project && $can(ProjectVoter::VIEW, $target) => Comment::onProject($target, $user),
            $target instanceof StoredFile && $can(FolderVoter::VIEW, $target) => Comment::onFile($target, $user),
            $target instanceof Contact && $can(ContactVoter::EDIT, $target) => Comment::onContact($target, $user),
            $target instanceof CalendarItem && $can(CalendarItemVoter::EDIT, $target) => Comment::onCalendarItem($target, $user),
            $target instanceof WikiPage && $target->isStatement() && !$target->isLocked() && $can(WikiVoter::EDIT, $target) => Comment::onWikiPage($target, $user),
            default => null,
        };
        if (null !== $comment) {
            $comment->setBody($text);
            $this->em->persist($comment);
            $this->em->flush();
            $this->notifier->commentAdded($comment, $user);
            $this->em->flush();

            return 'comment';
        }

        return match (true) {
            $target instanceof ForumTopic => $this->forumReply($target, $user, $text),
            $target instanceof CommunityPost => $this->communityReply($target, $user, $text),
            $target instanceof Message && MailReplyKind::DirectMessage === $kind && $can(MessageVoter::VIEW, $target) => $this->directReply($target, $user, $text),
            default => null,
        };
    }

    private function forumReply(ForumTopic $topic, User $user, string $text): ?string
    {
        if (null !== $topic->getOrganization()->getForumMergedAt()) {
            // the internal forum was taken over: answer in the topic it became
            $merged = $this->em->getRepository(CommunityTopic::class)->findOneBy(['legacyTopicId' => $topic->getId()]);
            $last = null === $merged ? null : $this->em->getRepository(CommunityPost::class)->findOneBy(['topic' => $merged], ['number' => 'DESC']);

            return null === $last ? null : $this->communityReply($last, $user, $text, false);
        }
        if (!$this->security->isGrantedForUser($user, ForumVoter::VIEW, $topic)) {
            return null;
        }
        $post = (new ForumPost($topic, $user))->setBody($text);
        $topic->addPost($post);
        $this->em->persist($post);
        $this->em->flush();
        $this->notifier->postAdded($post, $user);
        $this->em->flush();

        return 'forum';
    }

    private function communityReply(CommunityPost $post, User $user, string $text, bool $quoting = true): ?string
    {
        $settings = $this->publicSettings->forOrganization($post->getTopic()->getOrganization());
        $viewer = $this->community->viewerFor($settings, $user);
        $topic = $post->getTopic();
        if (null === $settings->getSlug() || !$viewer->canSeePost($post) || !$viewer->canReply($topic)) {
            return null;
        }
        $this->posting->reply($viewer, $topic, $text, $quoting ? $post->getNumber() : null);
        $this->em->flush();

        return 'community';
    }

    private function directReply(Message $original, User $user, string $text): ?string
    {
        $colleagues = $this->memberships->colleaguesOf($user);
        $recipients = array_values(array_filter(
            [$original->getAuthor(), ...$original->getRecipientUsers()->toArray()],
            static fn (?User $u): bool => null !== $u && $u !== $user && \in_array($u, $colleagues, true),
        ));
        if ([] === $recipients) {
            return null;
        }
        $subject = preg_match('/^(re|aw):/i', $original->getSubject()) ? $original->getSubject() : 'Re: '.$original->getSubject();
        $message = (new Message(MessageType::Internal))
            ->setAuthor($user)
            ->setFrom($user->getEmail(), $user->getName())
            ->setSubject($subject)
            ->setBody($text)
            ->setInReplyTo((string) $original->getId());
        foreach (array_unique($recipients, \SORT_REGULAR) as $recipient) {
            $message->addRecipientUser($recipient);
        }
        $this->em->persist($message);
        $this->em->flush();
        $this->notifier->directMessage($message, $user);
        $this->em->flush();

        return 'message';
    }
}
