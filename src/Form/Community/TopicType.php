<?php

declare(strict_types=1);

namespace App\Form\Community;

use App\Entity\CommunityCategory;
use App\Entity\Project;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * New topic: title, category, first post; for members of the organization a project (kept in internal categories only).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class TopicType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'community.field.title', 'constraints' => [new Assert\NotBlank(), new Assert\Length(min: 5, max: 200)], 'attr' => ['maxlength' => 200]])
            ->add('category', EntityType::class, [
                'label' => 'community.field.category',
                'class' => CommunityCategory::class,
                'choices' => $options['categories'],
                'choice_label' => 'name',
                'placeholder' => 1 === \count($options['categories']) ? false : 'community.field.category_choose',
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('body', TextareaType::class, BodyField::options($options['mentions']));
        if ([] !== $options['projects']) {
            $builder->add('project', EntityType::class, [
                'label' => 'nav.projects',
                'class' => Project::class,
                'choices' => $options['projects'],
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'mail.project.none',
                'help' => 'community.field.project_help',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['categories' => [], 'mentions' => [], 'projects' => []]);
        $resolver->setAllowedTypes('projects', 'array');
        $resolver->setAllowedTypes('categories', 'array');
        $resolver->setAllowedTypes('mentions', 'array');
    }
}
