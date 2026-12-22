<?php

declare(strict_types=1);

namespace App\Notification;

use App\Entity\CalendarItem;
use App\Entity\Comment;
use App\Entity\Contact;
use App\Entity\Draft;
use App\Entity\ForumPost;
use App\Entity\ForumTopic;
use App\Entity\MailAccount;
use App\Entity\Meeting;
use App\Entity\Message;
use App\Entity\Project;
use App\Entity\StoredFile;
use App\Entity\User;
use App\Entity\WikiPage;
use App\Entity\WikiRevision;
use App\Enum\MailReplyKind;
use App\Enum\NotificationType;
use App\Enum\PushCategory;
use App\Locale\Locales;
use App\Mail\ParticipantResolver;
use App\Repository\CommentRepository;
use App\Repository\WatchRepository;
use App\Security\Voter\CalendarItemVoter;
use App\Security\Voter\ContactVoter;
use App\Security\Voter\FolderVoter;
use App\Security\Voter\ForumVoter;
use App\Security\Voter\MeetingVoter;
use App\Security\Voter\MessageVoter;
use App\Security\Voter\ProjectVoter;
use App\Security\Voter\WikiVoter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Decides who is notified about what (comments, mentions, forum, assignments).
 * Mentions come first, so a mentioned person gets one "mentioned" instead of a generic notification.
 */
final readonly class ActivityNotifier
{
    public function __construct(
        private NotificationCenter $center,
        private WatchRepository $watches,
        private CommentRepository $comments,
        private ParticipantResolver $participants,
        private UrlGeneratorInterface $urls,
        private PushSender $push,
        private Security $security,
        private TranslatorInterface $translator,
    ) {
    }

    public function commentAdded(Comment $comment, User $actor): void
    {
        $target = $comment->getTarget();
        [$url, $subject, $access, $candidates, $interested] = match (true) {
            $target instanceof Message => [
                $this->urls->generate('mail_show', ['folder' => 'all', 'id' => $target->getId()]),
                $target->getSubject(),
                [MessageVoter::VIEW, $target],
                $this->participants->candidates($target),
                [...$target->getAssignees(), ...array_map(static fn (Comment $c): ?User => $c->getAuthor(), $target->getComments()->toArray())],
            ],
            $target instanceof Project => [
                $this->urls->generate('project_show', ['id' => $target->getId()]),
                $target->getName(),
                [ProjectVoter::VIEW, $target],
                $target->getOrganization()?->getMembers() ?? [],
                [...$this->watches->watchersOf($target), ...$this->authors($this->comments->forTarget($target))],
            ],
            $target instanceof StoredFile => [
                $this->urls->generate('file_show', ['id' => $target->getId()]),
                $target->getFilename(),
                [FolderVoter::VIEW, $target],
                $target->getOrganization()->getMembers(),
                [$target->getUploadedBy(), ...$this->authors($this->comments->forTarget($target))],
            ],
            $target instanceof Contact => [
                $this->urls->generate('contact_show', ['id' => $target->getId()]),
                $target->getDisplayName(),
                [ContactVoter::EDIT, $target],
                $target->getOrganization()?->getMembers() ?? [],
                $this->authors($this->comments->forTarget($target)),
            ],
            $target instanceof WikiPage => [
                $this->urls->generate('wiki_show', ['id' => $target->getId()]).'#comments',
                $target->getTitle(),
                [WikiVoter::EDIT, $target],
                $target->getOrganization()->getMembers(),
                [...array_map(static fn (WikiRevision $r): ?User => $r->getAuthor(), $target->getRevisions()->toArray()), ...$this->authors($this->comments->forTarget($target))],
            ],
            $target instanceof CalendarItem => [
                $this->urls->generate('calendar_item_show', ['id' => $target->getId()]).'#comments',
                $target->getTitle(),
                [CalendarItemVoter::EDIT, $target],
                $target->getOrganization()?->getMembers() ?? [],
                [$target->getCreatedBy(), ...$target->getAssignees(), ...$this->authors($this->comments->forTarget($target))],
            ],
        };

        $reply = [match (true) {
            $target instanceof Message => MailReplyKind::MessageComment,
            $target instanceof Project => MailReplyKind::ProjectComment,
            $target instanceof StoredFile => MailReplyKind::FileComment,
            $target instanceof Contact => MailReplyKind::ContactComment,
            $target instanceof WikiPage => MailReplyKind::WikiComment,
            $target instanceof CalendarItem => MailReplyKind::CalendarComment,
        }, (int) $target->getId()];
        $this->center->notify(NotificationCenter::mentions($comment->getBody(), $candidates), NotificationType::Mentioned, $subject, $url, $actor, $access, reply: $reply);
        $this->center->notify($interested, NotificationType::Comment, $subject, $url, $actor, $access, reply: $reply);
    }

    public function topicCreated(ForumTopic $topic, ForumPost $first, User $actor): void
    {
        $this->watches->watch($actor, $topic);
        $url = $this->topicUrl($topic);
        $access = [ForumVoter::VIEW, $topic->getBoard()];
        $reply = [MailReplyKind::ForumTopic, (int) $topic->getId()];
        $this->center->notify(NotificationCenter::mentions($first->getBody(), $topic->getOrganization()->getMembers()), NotificationType::Mentioned, $topic->getTitle(), $url, $actor, $access, reply: $reply);

        $watchers = $this->watches->watchersOf($topic->getBoard());
        foreach (array_filter([$topic->getBoard()->getProject(), $topic->getProject()]) as $project) {
            $watchers = [...$watchers, ...$this->watches->watchersOf($project)];
        }
        $this->center->notify($watchers, NotificationType::Topic, $topic->getTitle(), $url, $actor, $access, reply: $reply);
    }

    public function postAdded(ForumPost $post, User $actor): void
    {
        $topic = $post->getTopic();
        $url = $this->topicUrl($topic);
        $access = [ForumVoter::VIEW, $topic->getBoard()];
        $reply = [MailReplyKind::ForumTopic, (int) $topic->getId()];
        $this->center->notify(NotificationCenter::mentions($post->getBody(), $topic->getOrganization()->getMembers()), NotificationType::Mentioned, $topic->getTitle(), $url, $actor, $access, reply: $reply);
        $this->center->notify($this->watches->watchersOf($topic), NotificationType::Post, $topic->getTitle(), $url, $actor, $access, reply: $reply);
        $this->watches->watch($actor, $topic);
    }

    /**
     * @param iterable<User> $assignees newly assigned people
     */
    public function messageAssigned(Message $message, iterable $assignees, ?User $actor): void
    {
        $this->center->notify($assignees, NotificationType::Assigned, $message->getSubject(),
            $this->messageUrl($message), $actor, [MessageVoter::VIEW, $message]);
    }

    /**
     * @param iterable<User> $assignees newly assigned people
     */
    public function calendarAssigned(CalendarItem $item, iterable $assignees, User $actor): void
    {
        $this->center->notify($assignees, NotificationType::Assigned, $item->getTitle(),
            $this->urls->generate('calendar_item_show', ['id' => $item->getId()]), $actor);
    }

    /**
     * Direct message (internal) to the selected people.
     */
    public function directMessage(Message $message, User $actor): void
    {
        $this->center->notify($message->getRecipientUsers(), NotificationType::Message, $message->getSubject(),
            $this->messageUrl($message), $actor, [MessageVoter::VIEW, $message], reply: [MailReplyKind::DirectMessage, (int) $message->getId()]);
    }

    /**
     * Request from the public contact form: the assignee of the topic, otherwise everyone who sees the inbox.
     */
    public function contactRequest(Message $message): void
    {
        if (!$message->getAssignees()->isEmpty()) {
            $this->messageAssigned($message, $message->getAssignees(), null);

            return;
        }
        $account = $message->getMailAccount();
        if (null !== $account) {
            $this->center->notify($account->getOrganization()->getMembers(), NotificationType::Contact, $message->getSubject(),
                $this->messageUrl($message), null, [MessageVoter::VIEW, $message]);
        }
    }

    /**
     * Invitation to a meeting (or a new date or place); members already get the invitation by email.
     */
    public function meetingInvited(Meeting $meeting, User $actor, bool $changed = false): void
    {
        $this->notifyMembers($meeting, $actor, $changed ? NotificationType::MeetingChanged : NotificationType::Meeting);
    }

    public function meetingCancelled(Meeting $meeting, User $actor): void
    {
        $this->notifyMembers($meeting, $actor, NotificationType::MeetingCancelled);
    }

    private function notifyMembers(Meeting $meeting, User $actor, NotificationType $type): void
    {
        $this->center->notify($meeting->getOrganization()->getMembers(), $type,
            $meeting->getTitle().' ('.$meeting->getStartsAt()->format('d.m.Y H:i').')',
            $this->urls->generate('meeting_show', ['id' => $meeting->getId()]), $actor, [MeetingVoter::VIEW, $meeting], email: false);
    }

    /**
     * New mail in a shared inbox: one push per account and person (opt-in), nothing behind the bell.
     *
     * @param list<Message> $messages newly fetched messages that landed in the inbox
     */
    public function newMail(MailAccount $account, array $messages): void
    {
        if ([] === $messages || !$this->push->isEnabled()) {
            return;
        }
        foreach ($account->getOrganization()->getMembers() as $member) {
            if (!$member->wantsPush(PushCategory::Mail) || !$this->push->hasSubscription($member)) {
                continue;
            }
            $visible = array_values(array_filter($messages, fn (Message $m): bool => $this->security->isGrantedForUser($member, MessageVoter::VIEW, $m)));
            if ([] === $visible) {
                continue;
            }
            $latest = $visible[\count($visible) - 1];
            $title = $this->translator->trans('notification.push.mail_title', ['%count%' => \count($visible), '%account%' => $account->getName()]);
            $body = implode("\n", array_map(static fn (Message $m): string => ('' !== $m->getFromName() ? $m->getFromName() : $m->getFromAddress()).': '.$m->getSubject(), \array_slice(array_reverse($visible), 0, 3)));
            $url = 1 === \count($visible) ? $this->messageUrl($latest, 'inbox') : $this->urls->generate('mail_inbox');
            $this->center->push($member, PushCategory::Mail, new PushMessage($title, $url, 'rokoso-mail-'.$account->getId(), $body));
        }
    }

    /**
     * Sending a queued email failed: it lies under drafts again, the person has usually moved on by then.
     */
    public function sendFailed(Draft $draft): void
    {
        $this->center->notify([$draft->getOwner()], NotificationType::Undelivered, $this->subject($draft->getSubject()),
            $this->urls->generate('mail_compose', ['draft' => $draft->getId()]));
    }

    /**
     * Some or all recipients of a sent email did not get it.
     */
    public function undelivered(Message $message): void
    {
        $this->center->notify([$message->getAuthor()], NotificationType::Undelivered, $this->subject($message->getSubject()),
            $this->messageUrl($message, 'sent'), null, [MessageVoter::VIEW, $message]);
    }

    private function subject(string $subject): string
    {
        return '' !== $subject ? $subject : $this->translator->trans('mail.no_subject', locale: Locales::APP);
    }

    public function topicUrl(ForumTopic $topic): string
    {
        return $this->urls->generate('forum_topic_show', ['id' => $topic->getId()]);
    }

    private function messageUrl(Message $message, string $folder = 'all'): string
    {
        return $this->urls->generate('mail_show', ['folder' => $folder, 'id' => $message->getId()]);
    }

    /**
     * @param list<Comment> $comments
     *
     * @return list<User|null>
     */
    private function authors(array $comments): array
    {
        return array_map(static fn (Comment $c): ?User => $c->getAuthor(), $comments);
    }
}
