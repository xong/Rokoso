<?php

declare(strict_types=1);

namespace App\Service;

use App\Agent\AgentScope;
use App\Entity\Acknowledgement;
use App\Entity\AgentToken;
use App\Entity\CalendarItem;
use App\Entity\Comment;
use App\Entity\CommunityConversationMember;
use App\Entity\CommunityGroupMember;
use App\Entity\CommunityMember;
use App\Entity\CommunityMessage;
use App\Entity\CommunityPost;
use App\Entity\Draft;
use App\Entity\ForumPost;
use App\Entity\JoinRequest;
use App\Entity\MeetingResponse;
use App\Entity\Membership;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\Passkey;
use App\Entity\PollBallot;
use App\Entity\SecurityEvent;
use App\Entity\User;
use App\Enum\MessageType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Collects the personal data of a user as plain arrays (DSGVO Art. 15/20): profile, memberships
 * and the content they wrote themselves. Content of other people is not included.
 */
final readonly class AccountExport
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function export(User $user): array
    {
        return [
            'exported_at' => self::date(new \DateTimeImmutable()),
            'profile' => [
                'name' => $user->getName(),
                'email' => $user->getEmail(),
                'created_at' => self::date($user->getCreatedAt()),
                'two_factor' => $user->isTotpAuthenticationEnabled(),
                'notification_email' => $user->getNotificationEmail()->value,
                'mail_digest' => $user->wantsMailDigest(),
                'theme' => $user->getTheme()->value,
                'start_page' => $user->getStartPage(),
                'menu' => $user->getNavLayout(),
                'away_until' => $user->getAwayUntil()?->format('Y-m-d'),
            ],
            'acknowledgements' => array_map(static fn (Acknowledgement $a): array => [
                'topic' => $a->getTopic()?->getTitle(),
                'at' => self::date($a->getCreatedAt()),
            ], $this->find(Acknowledgement::class, 'user', $user)),
            'memberships' => array_map(static fn (Membership $m): array => [
                'organization' => $m->getOrganization()->getName(),
                'role' => $m->getRole()->value,
                'position' => $m->getPosition(),
                'term_ends_on' => $m->getTermEndsOn()?->format('Y-m-d'),
                'deputy' => $m->getDeputy()?->getName(),
                'since' => self::date($m->getCreatedAt()),
            ], $this->find(Membership::class, 'user', $user)),
            'internal_messages' => array_map(static fn (Message $m): array => [
                'date' => self::date($m->getDate()),
                'subject' => $m->getSubject(),
                'text' => $m->getTextBody(),
            ], array_values(array_filter($this->find(Message::class, 'author', $user), static fn (Message $m): bool => MessageType::Internal === $m->getType()))),
            'forum_posts' => array_map(static fn (ForumPost $p): array => [
                'date' => self::date($p->getCreatedAt()),
                'topic' => $p->getTopic()->getTitle(),
                'text' => $p->getBody(),
            ], $this->find(ForumPost::class, 'author', $user)),
            'public_forum_profiles' => array_map(fn (CommunityMember $m): array => [
                'organization' => $m->getOrganization()->getName(),
                'username' => $m->getUsername(),
                'name' => $m->getName(),
                'bio' => $m->getBio(),
                'avatar' => $m->getAvatar(),
                'email' => $m->getEmail()->value,
                'since' => self::date($m->getCreatedAt()),
                'groups' => array_map(static fn (CommunityGroupMember $g): array => [
                    'name' => $g->getGroup()->getName(),
                    'role' => $g->getRole()->value,
                    'pending' => $g->isPending(),
                    'since' => self::date($g->getCreatedAt()),
                ], $this->em->getRepository(CommunityGroupMember::class)->findBy(['member' => $m], ['id' => 'ASC'])),
                'posts' => array_map(static fn (CommunityPost $p): array => [
                    'date' => self::date($p->getCreatedAt()),
                    'topic' => $p->getTopic()->getTitle(),
                    'text' => $p->getBody(),
                ], $this->em->getRepository(CommunityPost::class)->findBy(['author' => $m], ['id' => 'ASC'])),
                'allow_messages' => $m->isAllowMessages(),
                // private conversations: who took part and the own messages (those of the others are theirs)
                'conversations' => array_map(fn (CommunityConversationMember $p): array => [
                    'subject' => $p->getConversation()->getSubject(),
                    'since' => self::date($p->getConversation()->getCreatedAt()),
                    'participants' => array_map(static fn (CommunityConversationMember $o): string => $o->getMember()->getUsername(), $p->getConversation()->getParticipants()),
                    'left' => $p->hasLeft(),
                    'messages' => array_map(static fn (CommunityMessage $message): array => [
                        'date' => self::date($message->getCreatedAt()),
                        'text' => $message->getBody(),
                    ], $this->em->getRepository(CommunityMessage::class)->findBy(['conversation' => $p->getConversation(), 'author' => $m], ['id' => 'ASC'])),
                ], $this->em->getRepository(CommunityConversationMember::class)->findBy(['member' => $m], ['id' => 'ASC'])),
            ], $this->em->getRepository(CommunityMember::class)->findBy(['user' => $user, 'deletedAt' => null], ['id' => 'ASC'])),
            'comments' => array_map(static fn (Comment $c): array => [
                'date' => self::date($c->getCreatedAt()),
                'text' => $c->getBody(),
            ], $this->find(Comment::class, 'author', $user)),
            'calendar_items' => array_map(static fn (CalendarItem $i): array => [
                'type' => $i->getType()->value,
                'title' => $i->getTitle(),
                'date' => self::date($i->getDate()),
                'description' => $i->getDescription(),
            ], $this->find(CalendarItem::class, 'createdBy', $user)),
            'meeting_answers' => array_map(static fn (MeetingResponse $r): array => [
                'meeting' => $r->getMeeting()->getTitle(),
                'date' => self::date($r->getMeeting()->getStartsAt()),
                'answer' => $r->getAnswer()->value,
                'deputy' => $r->getDeputy(),
            ], $this->find(MeetingResponse::class, 'user', $user)),
            'join_requests' => array_map(static fn (JoinRequest $r): array => [
                'organization' => $r->getOrganization()->getName(),
                'created_at' => self::date($r->getCreatedAt()),
                'note' => $r->getNote(),
            ], $this->find(JoinRequest::class, 'user', $user)),
            'poll_reasons' => array_map(static fn (PollBallot $b): array => [
                'poll' => $b->getPoll()->getTitle(),
                'reason' => $b->getReason(),
            ], array_values(array_filter($this->find(PollBallot::class, 'user', $user), static fn (PollBallot $b): bool => null !== $b->getReason()))),
            'drafts' => array_map(static fn (Draft $d): array => [
                'updated_at' => self::date($d->getUpdatedAt()),
                'to' => $d->getTo(),
                'subject' => $d->getSubject(),
                'body' => $d->getBody(),
            ], $this->find(Draft::class, 'owner', $user)),
            'notifications' => array_map(static fn (Notification $n): array => [
                'date' => self::date($n->getCreatedAt()),
                'subject' => $n->getSubject(),
                'read' => $n->isRead(),
            ], $this->find(Notification::class, 'recipient', $user)),
            'security_log' => array_map(static fn (SecurityEvent $e): array => [
                'date' => self::date($e->getCreatedAt()),
                'type' => $e->getType(),
                'detail' => $e->getDetail(),
                'ip' => $e->getIp(),
            ], $this->find(SecurityEvent::class, 'user', $user)),
            'agent_tokens' => array_map(static fn (AgentToken $t): array => [
                'name' => $t->getName(),
                'type' => $t->isPersonal() ? 'personal' : 'oauth',
                'scopes' => AgentScope::join($t->getScopes()),
                'created_at' => self::date($t->getCreatedAt()),
                'last_used_at' => null === $t->getLastUsedAt() ? null : self::date($t->getLastUsedAt()),
            ], $this->find(AgentToken::class, 'user', $user)),
            'passkeys' => array_map(static fn (Passkey $p): array => [
                'name' => $p->getName(),
                'created_at' => self::date($p->getCreatedAt()),
                'last_used_at' => null === $p->getLastUsedAt() ? null : self::date($p->getLastUsedAt()),
            ], $this->find(Passkey::class, 'user', $user)),
        ];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function find(string $class, string $field, User $user): array
    {
        return $this->em->getRepository($class)->findBy([$field => $user], ['id' => 'ASC']);
    }

    private static function date(\DateTimeInterface $date): string
    {
        return $date->format(\DATE_ATOM);
    }
}
