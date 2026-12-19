<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Implementation of an adopted resolution (many are demands to the city or school, whose outcome needs following up).
 */
enum ResolutionProgress: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Dropped = 'dropped';

    public function label(): string
    {
        return 'resolution.progress.'.$this->value;
    }

    /** Badge colours (Tailwind classes) */
    public function badge(): string
    {
        return match ($this) {
            self::Open => 'bg-slate-100 text-slate-700',
            self::InProgress => 'bg-sky-50 text-sky-700',
            self::Done => 'bg-emerald-50 text-emerald-700',
            self::Dropped => 'bg-red-50 text-red-700',
        };
    }
}
