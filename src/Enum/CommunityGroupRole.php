<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Role in a closed forum group.
 */
enum CommunityGroupRole: string
{
    case Member = 'member';
    /** Group leadership: invites, confirms, removes members and moderates the group */
    case Owner = 'owner';

    public function label(): string
    {
        return 'community.group.role.'.$this->value;
    }
}
