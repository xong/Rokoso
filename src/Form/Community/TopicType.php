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
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * New topic: title, category, first post; for members of the organization a project (kept in internal categories only).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class TopicType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<CommunityCategory> $categories */
        $categories = $options['categories'];
        // who reads along shows in the list when it differs: internal, groups, members only, public
        $grouped = \count(array_unique(array_map(static fn (CommunityCategory $c): string => $c->getAccess()->value, $categories))) > 1;
        $builder
            ->add('title', TextType::class, ['label' => 'community.field.title', 'constraints' => [new Assert\NotBlank(), new Assert\Length(min: 5, max: 200)], 'attr' => ['maxlength' => 200]])
            ->add('category', EntityType::class, [
                'label' => 'community.field.category',
                'class' => CommunityCategory::class,
                'choices' => $categories,
                'choice_label' => 'name',
                'group_by' => $grouped ? fn (CommunityCategory $c): string => $this->translator->trans($c->getAccess()->label()) : null,
                'placeholder' => 1 === \count($categories) ? false : 'community.field.category_choose',
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('body', TextareaType::class, BodyField::options($options['mentions']));
        if ([] !== $options['projects']) {
            $builder->add('project', EntityType::class, [
                'label' => 'project.single',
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
