<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityMember;
use App\Entity\CommunityNotification;
use App\Entity\PublicSettings;
use App\Enum\MailReplyKind;
use App\Enum\NotificationEmail;
use App\Locale\Locales;
use App\Mail\MailReplyAddresses;
use App\Repository\CommunityNotificationRepository;
use App\Repository\PublicSettingsRepository;
use App\Service\SystemMailer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Emails about forum notifications (opt-in per forum profile): instant = one mail per run with everything new
 * that is at least five minutes old (read in the meantime = no mail), daily = one summary from 7 o'clock.
 * Likes are never mailed.
 */
final readonly class CommunityMailer
{
    private const int DIGEST_HOUR = 7;

    public function __construct(
        private CommunityNotificationRepository $notifications,
        private PublicSettingsRepository $settings,
        private SystemMailer $mailer,
        private UrlGeneratorInterface $urls,
        private UriSigner $signer,
        private TranslatorInterface $translator,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
        private MailReplyAddresses $replies,
        private LocaleSwitcher $locales,
    ) {
    }

    /** @return int sent mails */
    public function sendDue(\DateTimeImmutable $now): int
    {
        $sent = 0;
        foreach ($this->notifications->membersWithUnmailed() as $member) {
            if (!$member->getUser()->isActive() || !$member->getUser()->isVerified()) {
                continue;
            }
            try {
                $sent += $this->sendFor($member, $now);
            } catch (\Throwable $e) {
                $this->logger->error('Forum notification mail to member {id} failed: {message}', ['id' => $member->getId(), 'message' => $e->getMessage()]);
            }
        }
        $this->em->flush();

        return $sent;
    }

    private function sendFor(CommunityMember $member, \DateTimeImmutable $now): int
    {
        $settings = $this->settings->findOneBy(['organization' => $member->getOrganization()]);
        if (null === $settings || !$settings->offers('forum')) {
            return 0;
        }
        if (NotificationEmail::Instant === $member->getEmail()) {
            $pending = $this->notifications->unmailed($member, $now->modify('-5 minutes'));
        } elseif (NotificationEmail::Daily === $member->getEmail() && (int) $now->format('G') >= self::DIGEST_HOUR
            && ($member->getLastDigestAt() ?? new \DateTimeImmutable('@0')) < $now->setTime(0, 0)) {
            $pending = $this->notifications->unmailed($member);
        } else {
            return 0;
        }
        if ([] === $pending) {
            return 0;
        }
        // in the language the person last used in the forum
        $this->locales->runWithLocale($member->getLocale() ?? Locales::APP,
            fn () => $this->send($settings, $member, $pending, NotificationEmail::Daily === $member->getEmail()));
        foreach ($pending as $notification) {
            $notification->markEmailed();
        }
        if (NotificationEmail::Daily === $member->getEmail()) {
            $member->setLastDigestAt($now);
        }

        return 1;
    }

    /**
     * @param list<CommunityNotification> $notifications
     */
    private function send(PublicSettings $settings, CommunityMember $member, array $notifications, bool $digest): void
    {
        $slug = (string) $settings->getSlug();
        $organization = $settings->getOrganization()->getName();
        $items = [];
        foreach ($notifications as $notification) {
            $post = $notification->getPost();
            $items[] = [
                'text' => $this->text($notification),
                'topic' => $post->getTopic()->getTitle(),
                'excerpt' => $post->getExcerpt(240),
                'date' => $notification->getCreatedAt(),
                'url' => $this->urls->generate('community_topic', ['slug' => $slug, 'id' => $post->getTopic()->getId(), 'number' => $post->getNumber()], UrlGeneratorInterface::ABSOLUTE_URL).'#post-'.$post->getNumber(),
            ];
        }
        $single = 1 === \count($items) && !$digest;
        $replyTo = $single ? $this->replies->address($member->getUser(), MailReplyKind::CommunityPost, (int) $notifications[0]->getPost()->getId()) : null;
        $this->mailer->send($member->getUser()->getEmail(), $single ? 'community.mail.notification_subject' : 'community.mail.digest_subject', 'community_notification', [
            'subject_params' => ['%org%' => $organization, '%text%' => $single ? $items[0]['text'] : '', '%count%' => \count($items)],
            'organization' => $organization,
            'items' => $items,
            'single' => $single,
            'forum_url' => $this->urls->generate('community_index', ['slug' => $slug], UrlGeneratorInterface::ABSOLUTE_URL),
            'settings_url' => $this->urls->generate('community_preferences', ['slug' => $slug], UrlGeneratorInterface::ABSOLUTE_URL),
            'reply_by_mail' => null !== $replyTo,
        ], $member->getDisplayName(), replyTo: $replyTo, unsubscribeUrl: $this->unsubscribeUrl($member));
    }

    public function text(CommunityNotification $notification): string
    {
        return $this->translator->trans('community.notification.'.$notification->getType()->value, [
            '%actor%' => $notification->getActor()?->getUsername() ?? $this->translator->trans('community.someone'),
            '%topic%' => $notification->getPost()->getTopic()->getTitle(),
        ]);
    }

    /**
     * Signed link that turns forum emails off (List-Unsubscribe); bound to the current address.
     */
    public function unsubscribeUrl(CommunityMember $member): string
    {
        return $this->signer->sign($this->urls->generate('community_unsubscribe', [
            'slug' => $this->settings->findOneBy(['organization' => $member->getOrganization()])?->getSlug() ?? 'x',
            'id' => $member->getId(),
            'email' => mb_strtolower($member->getUser()->getEmail()),
        ], UrlGeneratorInterface::ABSOLUTE_URL));
    }
}
