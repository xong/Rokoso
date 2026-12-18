<?php

declare(strict_types=1);

namespace App\Form\Community;

use App\Enum\CommunityGroupVisibility;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Name, description and rules of a closed forum group (data as array).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class GroupType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'community.group.name',
                'help' => 'community.group.name_help',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 80)],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'community.group.description',
                'required' => false,
                'constraints' => [new Assert\Length(max: 500)],
                'attr' => ['rows' => 2],
            ])
            ->add('visibility', EnumType::class, [
                'label' => 'community.group.visibility.label',
                'class' => CommunityGroupVisibility::class,
                'expanded' => true,
                'choice_label' => static fn (CommunityGroupVisibility $v): string => $v->label(),
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('membersInvite', CheckboxType::class, [
                'label' => 'community.group.members_invite',
                'help' => 'community.group.members_invite_help',
                'required' => false,
            ]);
    }
}
