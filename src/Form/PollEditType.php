<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Poll;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corrections to a running poll: wording and deadline. Kind, options and settings stay as voted on.
 *
 * @extends AbstractType<Poll>
 */
final class PollEditType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'poll.title'])
            ->add('description', TextareaType::class, ['label' => 'poll.description', 'required' => false, 'attr' => ['rows' => 3]])
            ->add('deadline', DateTimeType::class, [
                'label' => 'poll.deadline',
                'help' => 'poll.edit.deadline_help',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'constraints' => [new Assert\GreaterThan('now', message: 'poll.edit.deadline_past')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Poll::class]);
    }
}
