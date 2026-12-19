<?php

declare(strict_types=1);

namespace App\Form\Community;

use App\Entity\CommunityCategory;
use App\Enum\CommunityAccess;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Category of the public forum.
 *
 * @extends AbstractType<CommunityCategory>
 */
final class CategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'community.category.name'])
            ->add('slug', TextType::class, ['label' => 'community.category.slug', 'help' => 'community.category.slug_help', 'required' => false])
            ->add('description', TextareaType::class, ['label' => 'community.category.description', 'required' => false, 'attr' => ['rows' => 2]])
            ->add('color', ChoiceType::class, [
                'label' => 'community.category.color',
                'choices' => array_combine(CommunityCategory::COLORS, CommunityCategory::COLORS),
                'expanded' => true,
                'choice_attr' => static fn (string $color): array => ['style' => 'accent-color: '.$color, 'data-color' => $color],
                'choice_label' => static fn (string $color): string => 'community.category.colors.'.ltrim($color, '#'),
            ])
            ->add('access', EnumType::class, [
                'label' => 'community.category.access',
                'class' => CommunityAccess::class,
                // closed groups get their category when the group is created
                'choices' => [CommunityAccess::Public, CommunityAccess::Members, CommunityAccess::Organization],
                'expanded' => true,
                'choice_label' => static fn (CommunityAccess $access): string => $access->label(),
            ])
            ->add('moderatorsOnly', CheckboxType::class, ['label' => 'community.category.moderators_only', 'help' => 'community.category.moderators_only_help', 'required' => false])
            ->add('solutions', CheckboxType::class, ['label' => 'community.category.solutions', 'help' => 'community.category.solutions_help', 'required' => false]);

        // empty URL part: taken from the name
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (\is_array($data) && '' === trim((string) ($data['slug'] ?? '')) && '' !== trim((string) ($data['name'] ?? ''))) {
                $data['slug'] = CommunityCategory::slugify((string) $data['name']);
                $event->setData($data);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CommunityCategory::class]);
    }
}
