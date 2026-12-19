<?php

declare(strict_types=1);

namespace App\Form\Community;

use App\Entity\CommunityMember;
use App\Enum\NotificationEmail;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Own forum profile: shown name, about me, emails.
 *
 * @extends AbstractType<CommunityMember>
 */
final class PreferencesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'community.field.name', 'help' => 'community.field.name_help', 'required' => false])
            ->add('bio', TextareaType::class, ['label' => 'community.field.bio', 'required' => false, 'attr' => ['rows' => 4]])
            ->add('email', EnumType::class, [
                'label' => 'community.field.email',
                'class' => NotificationEmail::class,
                'choices' => NotificationEmail::forumCases(),
                'expanded' => true,
                'choice_label' => static fn (NotificationEmail $mode): string => 'community.email.'.$mode->value,
            ])
            ->add('allowMessages', CheckboxType::class, ['label' => 'community.field.allow_messages', 'help' => 'community.field.allow_messages_help', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CommunityMember::class]);
    }
}
