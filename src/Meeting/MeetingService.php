<?php

declare(strict_types=1);

namespace App\Meeting;

use App\Calendar\Ics;
use App\Entity\CalendarItem;
use App\Entity\Meeting;
use App\Entity\User;
use App\Enum\CalendarItemType;
use App\Mail\MailboxDelivery;
use App\Mail\OrganizationMailer;
use App\Notification\ActivityNotifier;
use App\Repository\CalendarItemRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Keeps the calendar entry of a meeting in sync and sends invitations with an .ics file.
 */
final readonly class MeetingService
{
    public function __construct(
        private EntityManagerInterface $em,
        private CalendarItemRepository $calendarItems,
        private OrganizationMailer $organizationMailer,
        private Environment $twig,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        private ActivityNotifier $notifier,
    ) {
    }

    /** Creates or updates the calendar event of the meeting (persisted, not flushed). */
    public function syncCalendar(Meeting $meeting): CalendarItem
    {
        $item = null === $meeting->getId() ? null : $this->calendarItems->findOneBy(['meeting' => $meeting]);
        if (null === $item) {
            $item = new CalendarItem($meeting->getCreatedBy())->setType(CalendarItemType::Event)->setMeeting($meeting);
            $this->em->persist($item);
        }
        $item->setTitle($this->calendarTitle($meeting))
            ->setStartsAt($meeting->getStartsAt())
            ->setEndsAt($meeting->getEffectiveEnd())
            ->setLocation($meeting->getLocation())
            ->setUrl($meeting->getVideoUrl())
            ->setOrganization($meeting->getOrganization())
            ->setProject($meeting->getProject());

        return $item;
    }

    /**
     * Sends the invitation, notifies the members and marks the meeting as invited (flushes when mailed).
     * Emails only go out from the organization's mailbox (members with the link to the meeting, guests without),
     * never as system mail: without a mailbox members only get the notification in Rokoso, guests nothing.
     *
     * @return array{members: MailboxDelivery, guests: MailboxDelivery}
     */
    public function invite(Meeting $meeting, User $sender): array
    {
        $changed = $meeting->hasUnannouncedChange();
        $meeting->markInvited();
        $this->notifier->meetingInvited($meeting, $sender, $changed);

        return $this->deliver($meeting, $sender, $changed ? 'meeting.invitation.subject_changed' : 'meeting.invitation.subject', 'email/mailbox_meeting.txt.twig', ['changed' => $changed]);
    }

    /**
     * Cancels the meeting. Whoever was invited is told the same way (notification, email from the organization's
     * mailbox); without an invitation nobody is, and null is returned.
     *
     * @return array{members: MailboxDelivery, guests: MailboxDelivery}|null
     */
    public function cancel(Meeting $meeting, User $sender, string $reason): ?array
    {
        $meeting->cancel($reason);
        $this->syncCalendar($meeting);
        if (null === $meeting->getInvitedAt()) {
            return null;
        }
        $this->notifier->meetingCancelled($meeting, $sender);

        return $this->deliver($meeting, $sender, 'meeting.invitation.subject_cancelled', 'email/mailbox_meeting_cancelled.txt.twig');
    }

    /**
     * One email per member (with the link to the meeting) and guest (without), with the .ics file attached.
     *
     * @param array<string, mixed> $context
     *
     * @return array{members: MailboxDelivery, guests: MailboxDelivery}
     */
    private function deliver(Meeting $meeting, User $sender, string $subjectKey, string $template, array $context = []): array
    {
        $organization = $meeting->getOrganization();
        $url = $this->urls->generate('meeting_show', ['id' => $meeting->getId()], UrlGeneratorInterface::ABSOLUTE_URL);
        $ics = ['body' => $this->ics($meeting, $url), 'filename' => 'sitzung.ics', 'mimeType' => 'text/calendar; charset=utf-8; method=PUBLISH'];
        $subject = $this->translator->trans($subjectKey, ['%title%' => $meeting->getTitle(), '%date%' => $meeting->getStartsAt()->format('d.m.Y')]);
        $context += ['meeting' => $meeting, 'sender' => $sender->getName()];

        $members = [];
        foreach ($organization->getMembers() as $member) {
            $members[mb_strtolower($member->getEmail())] = $member;
        }
        $guests = array_values(array_filter($meeting->getGuestEmailList(), static fn (string $guest): bool => !isset($members[$guest])));

        $memberDelivery = $this->organizationMailer->send($organization, $sender, array_map(static fn (User $member): string => $member->getEmail(), array_values($members)),
            $subject, $this->twig->render($template, $context + ['url' => $url]), $ics, $meeting->getProject());
        $guestDelivery = $this->organizationMailer->send($organization, $sender, $guests,
            $subject, $this->twig->render($template, $context), $ics, $meeting->getProject());

        return ['members' => $memberDelivery, 'guests' => $guestDelivery];
    }

    /** A cancelled meeting stays in the calendar, marked as such. */
    private function calendarTitle(Meeting $meeting): string
    {
        return $meeting->isCancelled()
            ? mb_substr($this->translator->trans('meeting.cancelled_title', ['%title%' => $meeting->getTitle()]), 0, 200)
            : $meeting->getTitle();
    }

    /** iCalendar (RFC 5545) file of the meeting. */
    public function ics(Meeting $meeting, string $url): string
    {
        $agenda = [];
        foreach ($meeting->getAgenda() as $item) {
            $agenda[] = 'TOP '.$item->getNumber().': '.$item->getTitle();
        }
        $description = trim(implode("\n", array_filter([$meeting->getDescription(), implode("\n", $agenda), $meeting->getVideoUrl(), $url])));

        $event = Ics::event('meeting-'.$meeting->getId().'@'.(parse_url($url, \PHP_URL_HOST) ?: 'rokoso'),
            $meeting->getStartsAt(), $meeting->getEffectiveEnd(), false, $this->calendarTitle($meeting), $description,
            $meeting->getLocation() ?? $meeting->getVideoUrl(), $url);
        if ($meeting->isCancelled()) {
            $event[] = 'STATUS:CANCELLED';
        }

        return Ics::document([$event], 'Sitzungen');
    }
}
