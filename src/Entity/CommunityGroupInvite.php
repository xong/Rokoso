<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Invitation link of a closed group. Rokoso sends no mail to addresses without an account, so the
 * leadership passes the link on itself (parents' letter, parents' evening). Only the hash of the token is kept.
 */
#[ORM\Entity]
#[ORM\Index(name: 'community_group_invite_token', columns: ['token_hash'])]
class CommunityGroupInvite
{
    public const array DAYS = [1, 7, 14, 30, 90];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64)]
    private string $tokenHash;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    /** At most this many people may join with the link, null = no limit */
    #[ORM\Column(nullable: true)]
    private ?int $maxUses = null;

    #[ORM\Column]
    private int $uses = 0;

    /** People who join with the link wait for confirmation by the leadership */
    #[ORM\Column]
    private bool $approval = true;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityGroup $group,
        string $token,
        int $days,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?CommunityMember $createdBy = null,
    ) {
        $this->tokenHash = self::hash($token);
        $this->createdAt = new \DateTimeImmutable();
        $this->expiresAt = $this->createdAt->modify('+'.max(1, $days).' days');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function newToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGroup(): CommunityGroup
    {
        return $this->group;
    }

    public function getCreatedBy(): ?CommunityMember
    {
        return $this->createdBy;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getMaxUses(): ?int
    {
        return $this->maxUses;
    }

    public function setMaxUses(?int $maxUses): static
    {
        $this->maxUses = null === $maxUses || $maxUses < 1 ? null : $maxUses;

        return $this;
    }

    public function getUses(): int
    {
        return $this->uses;
    }

    public function use(): static
    {
        ++$this->uses;

        return $this;
    }

    public function needsApproval(): bool
    {
        return $this->approval;
    }

    public function setApproval(bool $approval): static
    {
        $this->approval = $approval;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function revoke(): static
    {
        $this->revokedAt ??= new \DateTimeImmutable();

        return $this;
    }

    public function isRevoked(): bool
    {
        return null !== $this->revokedAt;
    }

    /** Can still be used: not revoked, not expired, uses left, group not archived. */
    public function isValid(): bool
    {
        return !$this->isRevoked()
            && $this->expiresAt > new \DateTimeImmutable()
            && (null === $this->maxUses || $this->uses < $this->maxUses)
            && !$this->group->isArchived();
    }
}
