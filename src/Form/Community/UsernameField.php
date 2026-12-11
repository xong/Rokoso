<?php

declare(strict_types=1);

namespace App\Form\Community;

use App\Entity\CommunityMember;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Options of the user name field (sign-up, joining); uniqueness is checked by the controller.
 */
final class UsernameField
{
    /**
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        return [
            'label' => 'community.field.username',
            'help' => 'community.field.username_help',
            'constraints' => [new Assert\NotBlank(), new Assert\Regex('/^'.CommunityMember::USERNAME_PATTERN.'$/i', message: 'community.username_invalid')],
            'attr' => ['autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'maxlength' => 20],
        ];
    }
}
