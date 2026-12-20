<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Text of a stored file (PDF or plain text) for the search, filled in the background by app:files:index.
 */
trait SearchableTextTrait
{
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $textContent = null;

    /** When the text was read (also set when nothing could be read, so a file is tried only once). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $textIndexedAt = null;

    public function getTextContent(): ?string
    {
        return $this->textContent;
    }

    public function getTextIndexedAt(): ?\DateTimeImmutable
    {
        return $this->textIndexedAt;
    }

    public function setTextContent(?string $text, \DateTimeImmutable $indexedAt): void
    {
        $this->textContent = '' === $text ? null : $text;
        $this->textIndexedAt = $indexedAt;
    }

    /** New content: read the text again. */
    protected function resetTextContent(): void
    {
        $this->textContent = null;
        $this->textIndexedAt = null;
    }
}
