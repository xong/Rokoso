<?php

declare(strict_types=1);

namespace App\Form\Community;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Answer in a topic; replyTo = number of the post answered to (set by the composer).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ReplyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('body', TextareaType::class, BodyField::options($options['mentions']))
            ->add('replyTo', HiddenType::class, ['required' => false, 'attr' => ['data-community-composer-target' => 'replyTo']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['mentions' => []]);
        $resolver->setAllowedTypes('mentions', 'array');
    }
}
