<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityConversation;
use App\Entity\CommunityConversationMember;
use App\Entity\CommunityMember;
use App\Entity\CommunityMessage;
use App\Enum\NotificationEmail;
use App\Enum\PushCategory;
use App\Locale\Locales;
use App\Notification\NotificationCenter;
use App\Notification\PushMessage;
use App\Repository\CommunityGroupRepository;
use App\Repository\PublicSettingsRepository;
use App\Service\SystemMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Private messages of the forum: who may write to whom, starting and answering conversations, notifying.
 *
 * Starting a conversation needs a trusted profile (first posts approved, or moderation) – or a closed group shared
 * with every recipient; answering is open to all participants. Recipients can switch messages off.
 * Push and mail never contain the text, only who wrote.
 */
final readonly class CommunityMessages
{
    /** Recipients per conversation besides the author */
    public const int MAX_RECIPIENTS = 10;

    public function __construct(
        private EntityManagerInterface $em,
        private CommunityGroupRepository $groups,
        private PublicSettingsRepository $settings,
        private NotificationCenter $center,
        private SystemMailer $mailer,
        private CommunityMailer $communityMailer,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private LocaleSwitcher $locales,
    ) {
    }

    /** May start conversations at all (button "Nachricht" and the list) */
    public function canWrite(Viewer $viewer): bool
    {
        return $viewer->canParticipate();
    }

    /** Translation key why $from may not write to $to; null = allowed */
    public function refusal(CommunityMember $from, CommunityMember $to): ?string
    {
        return match (true) {
            $from->isSuspended() => 'community.messages.refused.suspended',
            $to->getId() === $from->getId() => 'community.messages.refused.self',
            $to->isDeleted() || $to->getOrganization() !== $from->getOrganization() => 'community.messages.refused.unknown',
            !$to->isAllowMessages() => 'community.messages.refused.off',
            !$from->isTrusted() && !$to->isModerator() && !$this->groups->shareGroup($from, $to) => 'community.messages.refused.new',
            default => null,
        };
    }

    /**
     * @param list<CommunityMember> $recipients checked with refusal() before
     */
    public function start(CommunityMember $author, array $recipients, ?string $subject, string $body): CommunityConversation
    {
        $conversation = (new CommunityConversation($author->getOrganization()))->setSubject($subject);
        $conversation->addParticipant($author);
        foreach ($recipients as $recipient) {
            $conversation->addParticipant($recipient);
        }
        $this->em->persist($conversation);
        // the notifications link to the conversation, so it needs its id first
        $this->em->flush();
        $this->reply($conversation, $author, $body);

        return $conversation;
    }

    /** Adds a message; the author has read everything, the others are notified (not flushed) */
    public function reply(CommunityConversation $conversation, CommunityMember $author, string $body): CommunityMessage
    {
        $message = new CommunityMessage($conversation, $author, trim($body));
        $this->em->persist($message);
        $conversation->touch($message->getCreatedAt());
        foreach ($conversation->getParticipants() as $participant) {
            if ($participant->getMember()->getId() === $author->getId()) {
                $participant->rejoin()->markRead($message->getCreatedAt());
            } elseif (!$participant->hasLeft() && !$participant->getMember()->isDeleted()) {
                // unread already: the mail went out for the earlier message and is not repeated
                $alreadyUnread = $participant->isUnread();
                $participant->markUnread($message->getCreatedAt());
                $this->notify($participant, $author, $alreadyUnread);
            }
        }

        return $message;
    }

    /** Push and mail in the language the recipient last used in the forum. */
    private function notify(CommunityConversationMember $participant, CommunityMember $author, bool $alreadyUnread): void
    {
        $this->locales->runWithLocale($participant->getMember()->getLocale() ?? Locales::APP, fn () => $this->sendNotice($participant, $author, $alreadyUnread));
    }

    private function sendNotice(CommunityConversationMember $participant, CommunityMember $author, bool $alreadyUnread): void
    {
        $member = $participant->getMember();
        $conversation = $participant->getConversation();
        $slug = (string) $this->settings->forOrganization($conversation->getOrganization())->getSlug();
        $url = $this->urls->generate('community_conversation', ['slug' => $slug, 'id' => $conversation->getId() ?? 0], UrlGeneratorInterface::ABSOLUTE_URL);
        $text = $this->translator->trans('community.messages.notification', ['%actor%' => '@'.$author->getUsername()]);
        $this->center->push($member->getUser(), PushCategory::Community, new PushMessage(
            $conversation->getOrganization()->getName(), $url, 'community-conversation-'.$conversation->getId(), $text,
        ));
        if ($alreadyUnread || NotificationEmail::Off === $member->getEmail()) {
            return;
        }
        $organization = $conversation->getOrganization()->getName();
        $this->mailer->send($member->getUser()->getEmail(), 'community.mail.notification_subject', 'community_notification', [
            'subject_params' => ['%org%' => $organization, '%text%' => $text, '%count%' => 1],
            'organization' => $organization,
            'items' => [['text' => $text, 'topic' => null, 'excerpt' => null, 'date' => new \DateTimeImmutable(), 'url' => $url, 'button' => 'community.messages.open_button']],
            'single' => true,
            'forum_url' => $this->urls->generate('community_index', ['slug' => $slug], UrlGeneratorInterface::ABSOLUTE_URL),
            'settings_url' => $this->urls->generate('community_preferences', ['slug' => $slug], UrlGeneratorInterface::ABSOLUTE_URL),
        ], $member->getDisplayName(), unsubscribeUrl: $this->communityMailer->unsubscribeUrl($member));
    }
}
