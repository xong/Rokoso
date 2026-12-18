<?php

declare(strict_types=1);

namespace App\Form\Community;

use App\Form\NewPasswordType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType as SymfonyPasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;

/**
 * Password for a forum account: accounts that signed up by mail link set a first one, the others confirm the current one.
 *
 * @extends AbstractType<null>
 */
final class PasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['has_password']) {
            $builder->add('currentPassword', SymfonyPasswordType::class, [
                'label' => 'user.current_password',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [new UserPassword(message: 'user.wrong_password')],
            ]);
        }
        $builder->add('plainPassword', NewPasswordType::class);
    }

    /** Not "password": that is the prefix of the single password field and its widget in the form theme */
    public function getBlockPrefix(): string
    {
        return 'forum_password';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['has_password' => false]);
        $resolver->setAllowedTypes('has_password', 'bool');
    }
}
