<?php

declare(strict_types=1);

namespace App\Form\Community;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Forum profile for someone who is already logged in.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class JoinType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('username', TextType::class, UsernameField::options())
            ->add('name', TextType::class, ['label' => 'community.field.name', 'help' => 'community.field.name_help', 'required' => false, 'constraints' => [new Assert\Length(max: 80)]])
            ->add('notify', CheckboxType::class, ['label' => 'community.field.notify', 'help' => 'community.field.notify_help', 'required' => false])
            // the forum is for parents, not for pupils (Art. 8 GDPR)
            ->add('adult', CheckboxType::class, ['label' => 'community.field.adult', 'mapped' => false, 'constraints' => [new Assert\IsTrue(message: 'community.field.adult_required')]]);
    }
}
