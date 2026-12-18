<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Whether people outside a closed forum group know that it exists.
 */
enum CommunityGroupVisibility: string
{
    /** Name and description in the group list; forum members may ask to join */
    case Listed = 'listed';
    /** Only members (and people with an invitation link) see the group */
    case Hidden = 'hidden';

    public function label(): string
    {
        return 'community.group.visibility.'.$this->value;
    }

    public function help(): string
    {
        return 'community.group.visibility.'.$this->value.'_help';
    }
}
