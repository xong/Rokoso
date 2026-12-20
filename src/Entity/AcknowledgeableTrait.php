<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Flag of an {@see Acknowledgeable} topic. */
trait AcknowledgeableTrait
{
    /** Members are asked to confirm that they have read the topic. */
    #[ORM\Column(options: ['default' => false])]
    private bool $acknowledgeRequired = false;

    public function isAcknowledgeRequired(): bool
    {
        return $this->acknowledgeRequired;
    }

    public function setAcknowledgeRequired(bool $required): static
    {
        $this->acknowledgeRequired = $required;

        return $this;
    }
}
