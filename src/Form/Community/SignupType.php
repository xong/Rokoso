<?php

declare(strict_types=1);

namespace App\Form\Community;

use App\Participation\PublicGuard;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Sign-up for the public forum: email address and user name; the account is confirmed by the link in the mail.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class SignupType extends AbstractType
{
    public function __construct(private readonly PublicGuard $guard)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, ['label' => 'public.field.email', 'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 180)], 'attr' => ['autocomplete' => 'email']])
            ->add('username', TextType::class, UsernameField::options())
            ->add('name', TextType::class, ['label' => 'community.field.name', 'help' => 'community.field.name_help', 'required' => false, 'constraints' => [new Assert\Length(max: 80)], 'attr' => ['autocomplete' => 'name']])
            ->add('notify', CheckboxType::class, ['label' => 'community.field.notify', 'help' => 'community.field.notify_help', 'required' => false])
            // the forum is for parents, not for pupils (Art. 8 GDPR)
            ->add('adult', CheckboxType::class, ['label' => 'community.field.adult', 'mapped' => false, 'constraints' => [new Assert\IsTrue(message: 'community.field.adult_required')]])
            ->add('consent', CheckboxType::class, ['label' => 'public.field.consent', 'constraints' => [new Assert\IsTrue(message: 'public.consent_required')]]);
        $this->guard->addFields($builder);
    }
}
