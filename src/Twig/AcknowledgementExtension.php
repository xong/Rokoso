<?php

declare(strict_types=1);

namespace App\Twig;

use App\Acknowledgement\Acknowledgements;
use App\Entity\Acknowledgeable;
use App\Entity\Acknowledgement;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

/** Twig: acknowledgement_status(topic), acknowledgement_of(topic) for the box „Zur Kenntnis nehmen“. */
final readonly class AcknowledgementExtension
{
    public function __construct(private Acknowledgements $acknowledgements, private Security $security)
    {
    }

    /** @return array{confirmed: list<Acknowledgement>, missing: list<User>, total: int} */
    #[AsTwigFunction('acknowledgement_status')]
    public function status(Acknowledgeable $topic): array
    {
        return $this->acknowledgements->status($topic);
    }

    #[AsTwigFunction('acknowledgement_of')]
    public function of(Acknowledgeable $topic): ?Acknowledgement
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->acknowledgements->confirmation($user, $topic) : null;
    }
}
