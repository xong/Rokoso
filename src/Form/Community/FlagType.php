<?php

declare(strict_types=1);

namespace App\Form\Community;

use App\Enum\CommunityFlagReason;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Report of a post to the moderation.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class FlagType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('reason', EnumType::class, [
                'label' => 'community.flag.reason_label',
                'class' => CommunityFlagReason::class,
                'expanded' => true,
                'choice_label' => static fn (CommunityFlagReason $reason): string => $reason->label(),
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('message', TextareaType::class, ['label' => 'community.flag.message', 'required' => false, 'constraints' => [new Assert\Length(max: 1000)], 'attr' => ['rows' => 3]]);
    }
}
