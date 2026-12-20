<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MailReplyKind;
use App\Repository\MailReplyAddressRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Personal reply address of a notification: "postfach+r<code>@…" of the organization's mailbox stands for
 * "this person answers on this item". One code per person and item, so every mail about the item has the same address.
 */
#[ORM\Entity(repositoryClass: MailReplyAddressRepository::class)]
#[ORM\UniqueConstraint(name: 'mail_reply_address_code', columns: ['code'])]
#[ORM\UniqueConstraint(name: 'mail_reply_address_target', columns: ['user_id', 'kind', 'target_id'])]
class MailReplyAddress
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** 16 hex characters: lower case only, because some servers change the case of addresses */
    #[ORM\Column(length: 16)]
    private string $code;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $usedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Organization $organization,
        #[ORM\Column(length: 20, enumType: MailReplyKind::class)]
        private MailReplyKind $kind,
        #[ORM\Column]
        private int $targetId,
    ) {
        $this->code = bin2hex(random_bytes(8));
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getKind(): MailReplyKind
    {
        return $this->kind;
    }

    public function getTargetId(): int
    {
        return $this->targetId;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUsedAt(): ?\DateTimeImmutable
    {
        return $this->usedAt;
    }

    public function markUsed(): static
    {
        $this->usedAt = new \DateTimeImmutable();

        return $this;
    }
}
