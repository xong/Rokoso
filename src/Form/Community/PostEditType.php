<?php

declare(strict_types=1);

namespace App\Form\Community;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Editing a post; the first post also changes the title.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class PostEditType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['with_title']) {
            $builder->add('title', TextType::class, ['label' => 'community.field.title', 'constraints' => [new Assert\NotBlank(), new Assert\Length(min: 5, max: 200)], 'attr' => ['maxlength' => 200]]);
        }
        $builder->add('body', TextareaType::class, BodyField::options($options['mentions']));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['with_title' => false, 'mentions' => []]);
        $resolver->setAllowedTypes('with_title', 'bool');
        $resolver->setAllowedTypes('mentions', 'array');
    }
}
