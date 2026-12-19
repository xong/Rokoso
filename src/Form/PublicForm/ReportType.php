<?php

declare(strict_types=1);

namespace App\Form\PublicForm;

use App\Entity\Facility;
use App\Participation\PublicGuard;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Election result of a facility: representative (required), deputy (optional) and who reports.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ReportType extends AbstractType
{
    public function __construct(private readonly PublicGuard $guard)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $text = static fn (string $label, bool $required = false, int $max = 80): array => [
            'label' => $label, 'required' => $required, 'attr' => ['autocomplete' => 'off'],
            'constraints' => array_merge($required ? [new Assert\NotBlank()] : [], [new Assert\Length(max: max(1, $max))]),
        ];
        $builder
            ->add('facility', EntityType::class, [
                'label' => 'public.report.facility',
                'class' => Facility::class,
                'choices' => $options['facilities'],
                'choice_label' => static fn (Facility $f): string => $f->getName().(null !== $f->getNumber() ? ' ('.$f->getNumber().')' : ''),
                'placeholder' => 'public.report.facility_choose',
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('electedOn', DateType::class, [
                'label' => 'public.report.elected_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new Assert\NotNull(), new Assert\LessThanOrEqual('today')],
            ])
            ->add('repFirstName', TextType::class, $text('contact.first_name', true))
            ->add('repLastName', TextType::class, $text('contact.last_name', true))
            ->add('repEmail', EmailType::class, ['label' => 'contact.email', 'attr' => ['autocomplete' => 'off'], 'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 180)]])
            ->add('repPhone', TelType::class, $text('contact.phone', false, 40))
            ->add('depFirstName', TextType::class, $text('contact.first_name'))
            ->add('depLastName', TextType::class, $text('contact.last_name'))
            ->add('depEmail', EmailType::class, ['label' => 'contact.email', 'required' => false, 'attr' => ['autocomplete' => 'off'], 'constraints' => [new Assert\Email(), new Assert\Length(max: 180)]])
            ->add('depPhone', TelType::class, $text('contact.phone', false, 40))
            ->add('reporterName', TextType::class, ['label' => 'public.report.reporter_name', 'help' => 'public.report.reporter_help', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 120)]])
            ->add('reporterEmail', EmailType::class, ['label' => 'public.field.email', 'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 180)]])
            ->add('note', TextareaType::class, ['label' => 'public.report.note', 'required' => false, 'attr' => ['rows' => 3], 'constraints' => [new Assert\Length(max: 1000)]])
            ->add('consent', CheckboxType::class, ['label' => 'public.report.consent', 'constraints' => [new Assert\IsTrue(message: 'public.consent_required')]]);
        $this->guard->addFields($builder);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('facilities');
        $resolver->setAllowedTypes('facilities', 'array');
        $resolver->setDefault('constraints', [new Assert\Callback(static function (mixed $data, ExecutionContextInterface $context): void {
            // a deputy needs a name once anything about them is given
            if (\is_array($data) && '' !== trim(($data['depEmail'] ?? '').($data['depPhone'] ?? '')) && '' === trim(($data['depFirstName'] ?? '').($data['depLastName'] ?? ''))) {
                $context->buildViolation('facility.person_name_required')->atPath('[depLastName]')->addViolation();
            }
        })]);
    }
}
