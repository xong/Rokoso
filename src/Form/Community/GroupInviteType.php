<?php

declare(strict_types=1);

namespace App\Form\Community;

use App\Entity\CommunityGroupInvite;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * New invitation link of a closed group: validity, number of uses, confirmation by the leadership.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class GroupInviteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('days', ChoiceType::class, [
                'label' => 'community.group.invite.days',
                'choices' => array_combine(array_map(static fn (int $d): string => 'community.group.invite.days_'.$d, CommunityGroupInvite::DAYS), CommunityGroupInvite::DAYS),
                'constraints' => [new Assert\Choice(choices: CommunityGroupInvite::DAYS)],
            ])
            ->add('maxUses', IntegerType::class, [
                'label' => 'community.group.invite.max_uses',
                'help' => 'community.group.invite.max_uses_help',
                'required' => false,
                'constraints' => [new Assert\Range(min: 1, max: 1000)],
                'attr' => ['min' => 1, 'max' => 1000, 'class' => 'w-28'],
            ])
            ->add('approval', CheckboxType::class, [
                'label' => 'community.group.invite.approval',
                'help' => 'community.group.invite.approval_help',
                'required' => false,
            ]);
    }
}
