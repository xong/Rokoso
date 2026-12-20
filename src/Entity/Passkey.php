<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PasskeyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A passkey (WebAuthn credential) to sign in without a password, see App\Security\Passkeys.
 */
#[ORM\Entity(repositoryClass: PasskeyRepository::class)]
#[ORM\UniqueConstraint(columns: ['credential_hash'])]
class Passkey
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        /** SHA-256 (hex) of the raw credential id, which can be longer than an index allows */
        #[ORM\Column(length: 64)]
        private string $credentialHash,
        /** The credential record (public key, counter …) as JSON of the WebAuthn library */
        #[ORM\Column(type: Types::TEXT)]
        private string $record,
        #[ORM\Column(length: 100)]
        private string $name,
    ) {
        $this->name = mb_substr(trim($name), 0, 100);
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function hashCredentialId(string $rawId): string
    {
        return hash('sha256', $rawId);
    }

    public function used(string $record, \DateTimeImmutable $at): void
    {
        $this->record = $record;
        $this->lastUsedAt = $at;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getRecord(): string
    {
        return $this->record;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }
}
