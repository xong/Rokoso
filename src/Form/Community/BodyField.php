<?php

declare(strict_types=1);

namespace App\Form\Community;

use App\Entity\CommunityPost;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Markdown text of a post with @-mentions (mention controller) and quoting (community-composer controller).
 */
final class BodyField
{
    /**
     * @param list<string> $mentions user names for the autocompletion
     *
     * @return array<string, mixed>
     */
    public static function options(array $mentions = []): array
    {
        return [
            'label' => 'community.field.body',
            'help' => 'community.field.body_help',
            'empty_data' => '',
            'constraints' => [new Assert\NotBlank(), new Assert\Length(min: 2, max: CommunityPost::MAX_LENGTH)],
            'attr' => [
                'rows' => 8,
                // read by community/_body.html.twig for the wrapper with the mention controller
                'data-mention-names-value' => json_encode($mentions, \JSON_THROW_ON_ERROR),
                'data-mention-target' => 'input',
                'data-community-composer-target' => 'body',
                'data-action' => 'input->mention#update keydown->mention#key blur->mention#close',
            ],
        ];
    }
}
