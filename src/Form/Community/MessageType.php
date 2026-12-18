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
 * Private message: a new conversation (recipients by user name, optional subject) or an answer (text only).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class MessageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['new']) {
            $builder
                ->add('recipients', TextType::class, [
                    'label' => 'community.messages.recipients',
                    'help' => 'community.messages.recipients_help',
                    'empty_data' => '',
                    'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 300)],
                    'attr' => ['autocomplete' => 'off', 'autocapitalize' => 'none', 'spellcheck' => 'false'],
                ])
                ->add('subject', TextType::class, [
                    'label' => 'community.messages.subject',
                    'required' => false,
                    'constraints' => [new Assert\Length(max: 200)],
                ]);
        }
        $builder->add('body', TextareaType::class, ['label' => 'community.messages.body', 'help' => 'community.messages.body_help'] + BodyField::options());
    }

    public function getBlockPrefix(): string
    {
        return 'community_message';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['new' => false]);
        $resolver->setAllowedTypes('new', 'bool');
    }
}
