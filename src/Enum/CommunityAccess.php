<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Who may read a category of the public forum; writing always needs a forum account.
 */
enum CommunityAccess: string
{
    /** Everyone, also without an account (and search engines) */
    case Public = 'public';
    /** Only people with a forum account of the organization */
    case Members = 'members';
    /** Only full members of the organization – the former internal forum (Entscheidung 113) */
    case Organization = 'organization';
    /** Only the members of the group the category belongs to (closed group, {@see \App\Entity\CommunityGroup}) */
    case Group = 'group';

    public function label(): string
    {
        return 'community.access.'.$this->value;
    }
}
