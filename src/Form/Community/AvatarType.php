<?php

declare(strict_types=1);

namespace App\Form\Community;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Upload of the picture of a forum profile.
 *
 * @extends AbstractType<null>
 */
final class AvatarType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('file', FileType::class, [
            'label' => 'community.avatar.file',
            'help' => 'form.image_help',
            'attr' => ['accept' => 'image/*'],
            'constraints' => [new Assert\NotNull(message: 'community.avatar.missing'), new Assert\Image(maxSize: '2M')],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'forum_avatar';
    }
}
