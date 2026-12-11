<?php

declare(strict_types=1);

namespace App\Form\Community;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Suspending a forum member (can still read, but no longer write).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class SuspendType extends AbstractType
{
    public const array DAYS = [1, 7, 30, 365];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('days', ChoiceType::class, [
                'label' => 'community.suspend.days',
                'choices' => array_combine(self::DAYS, self::DAYS),
                'choice_label' => static fn (int $days): string => 'community.suspend.days_'.$days,
            ])
            ->add('reason', TextType::class, ['label' => 'community.suspend.reason', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 500)]]);
    }
}
