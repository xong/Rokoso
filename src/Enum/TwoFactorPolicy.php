<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Who in an organization must use two-factor login (TOTP) to work in it.
 */
enum TwoFactorPolicy: string
{
    case Off = 'off';
    case Admins = 'admins';
    case All = 'all';

    public function label(): string
    {
        return 'organization.two_factor.'.$this->value;
    }
}
