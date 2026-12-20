<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\NotificationEmail;
use App\Repository\CommunityMemberRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Forum profile of a Rokoso account in the public forum of one organization (user name, trust, moderation, email setting).
 * New people start at trust level 0: their first posts wait for approval.
 */
#[ORM\Entity(repositoryClass: CommunityMemberRepository::class)]
// not unique: a deleted (anonymised) profile stays, and the account may join again with a new one
#[ORM\Index(name: 'community_member_user', columns: ['organization_id', 'user_id'])]
#[ORM\UniqueConstraint(name: 'community_member_username', columns: ['organization_id', 'username'])]
#[UniqueEntity(fields: ['organization', 'username'], message: 'community.username_taken', errorPath: 'username')]
class CommunityMember
{
    /** Approved posts after which posts appear without review */
    public const int REVIEWED_POSTS = 2;
    public const string USERNAME_PATTERN = '[a-z0-9][a-z0-9_.\-]{1,18}[a-z0-9]';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^'.self::USERNAME_PATTERN.'$/', message: 'community.username_invalid')]
    private string $username = '';

    /** Optional full name shown next to the user name */
    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80)]
    private ?string $name = null;

    #[ORM\Column(length: 1000, nullable: true)]
    #[Assert\Length(max: 1000)]
    private ?string $bio = null;

    /** Picture of this forum profile (path below public/, see ImageUploader); null = initials */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $avatar = null;

    /** Others may start private conversations with this profile */
    #[ORM\Column(options: ['default' => true])]
    private bool $allowMessages = true;

    /** 0 = new (posts are reviewed), 1 = trusted */
    #[ORM\Column(type: 'smallint')]
    private int $trustLevel = 0;

    #[ORM\Column]
    private int $approvedPosts = 0;

    #[ORM\Column]
    private int $postCount = 0;

    #[ORM\Column]
    private int $likesReceived = 0;

    #[ORM\Column]
    private bool $moderator = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $suspendedUntil = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $suspendReason = null;

    /** Email about answers and mentions only with consent (sign-up checkbox or preferences) */
    #[ORM\Column(length: 10, enumType: NotificationEmail::class)]
    private NotificationEmail $email = NotificationEmail::Off;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastDigestAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt = null;

    /** Language last used in the forum: push and email notifications follow it (null = German) */
    #[ORM\Column(length: 5, nullable: true)]
    private ?string $locale = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Organization $organization,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(?string $username): static
    {
        $this->username = mb_strtolower(trim((string) $username));

        return $this;
    }

    /**
     * Suggestion from a name or email address: lower case, allowed characters only.
     */
    public static function suggestUsername(string $source): string
    {
        $source = strtr(mb_strtolower(explode('@', $source)[0]), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', ' ' => '.']);
        $username = trim((string) preg_replace('/[^a-z0-9_.\-]+/', '', $source), '._-');

        return mb_substr(str_pad($username, 3, '0'), 0, 20);
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = null === $name || '' === trim($name) ? null : trim($name);

        return $this;
    }

    /** Name for avatars and lists: full name if given, otherwise the user name */
    public function getDisplayName(): string
    {
        return $this->name ?? $this->username;
    }

    public function getBio(): ?string
    {
        return $this->bio;
    }

    public function setBio(?string $bio): static
    {
        $this->bio = null === $bio || '' === trim($bio) ? null : trim($bio);

        return $this;
    }

    public function isAllowMessages(): bool
    {
        return $this->allowMessages;
    }

    public function setAllowMessages(bool $allowMessages): static
    {
        $this->allowMessages = $allowMessages;

        return $this;
    }

    public function getAvatar(): ?string
    {
        return $this->avatar;
    }

    public function setAvatar(?string $avatar): static
    {
        $this->avatar = $avatar;

        return $this;
    }

    public function getTrustLevel(): int
    {
        return $this->trustLevel;
    }

    public function setTrustLevel(int $trustLevel): static
    {
        $this->trustLevel = max(0, min(1, $trustLevel));

        return $this;
    }

    public function isTrusted(): bool
    {
        return $this->trustLevel > 0 || $this->moderator;
    }

    public function getApprovedPosts(): int
    {
        return $this->approvedPosts;
    }

    /** Counts an approved post; after enough of them posts no longer need a review. */
    public function countApprovedPost(): static
    {
        ++$this->approvedPosts;
        if ($this->approvedPosts >= self::REVIEWED_POSTS && 0 === $this->trustLevel) {
            $this->trustLevel = 1;
        }

        return $this;
    }

    public function getPostCount(): int
    {
        return $this->postCount;
    }

    public function addPostCount(int $delta): static
    {
        $this->postCount = max(0, $this->postCount + $delta);

        return $this;
    }

    public function getLikesReceived(): int
    {
        return $this->likesReceived;
    }

    public function addLikesReceived(int $delta): static
    {
        $this->likesReceived = max(0, $this->likesReceived + $delta);

        return $this;
    }

    public function isModerator(): bool
    {
        return $this->moderator;
    }

    public function setModerator(bool $moderator): static
    {
        $this->moderator = $moderator;

        return $this;
    }

    public function getSuspendedUntil(): ?\DateTimeImmutable
    {
        return $this->suspendedUntil;
    }

    public function getSuspendReason(): ?string
    {
        return $this->suspendReason;
    }

    public function suspend(?\DateTimeImmutable $until, ?string $reason): static
    {
        $this->suspendedUntil = $until;
        $this->suspendReason = null === $until || null === $reason || '' === trim($reason) ? null : mb_substr(trim($reason), 0, 500);

        return $this;
    }

    public function isSuspended(): bool
    {
        return null !== $this->suspendedUntil && $this->suspendedUntil > new \DateTimeImmutable();
    }

    public function getEmail(): NotificationEmail
    {
        return $this->email;
    }

    public function setEmail(NotificationEmail $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getLastDigestAt(): ?\DateTimeImmutable
    {
        return $this->lastDigestAt;
    }

    public function setLastDigestAt(?\DateTimeImmutable $lastDigestAt): static
    {
        $this->lastDigestAt = $lastDigestAt;

        return $this;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function touch(): static
    {
        $this->lastSeenAt = new \DateTimeImmutable();

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isDeleted(): bool
    {
        return null !== $this->deletedAt;
    }

    /**
     * Account deleted: posts stay, the profile is emptied (like Discourse "anonymize").
     */
    public function anonymize(): static
    {
        $this->deletedAt = new \DateTimeImmutable();
        $this->username = 'geloescht'.$this->id;
        $this->name = null;
        $this->bio = null;
        $this->avatar = null;
        $this->moderator = false;
        $this->email = NotificationEmail::Off;

        return $this;
    }
}
