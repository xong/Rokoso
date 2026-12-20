<?php

declare(strict_types=1);

namespace App\Entity;

/**
 * Topic whose readers can be asked to confirm that they have read it ("zur Kenntnis genommen"): topics of the
 * internal forum and internal topics of the merged forum ({@see \App\Acknowledgement\Acknowledgements}).
 */
interface Acknowledgeable
{
    public function getId(): ?int;

    public function getTitle(): string;

    public function getOrganization(): Organization;

    public function isAcknowledgeRequired(): bool;

    public function setAcknowledgeRequired(bool $required): static;
}
