<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Decision: yes/no/abstain; choice: free options (single or multiple); schedule: date finding (yes/maybe/no per slot);
 * election: candidates for one or more seats (plus abstention); ranking: options put in order (points like a Borda count).
 */
enum PollKind: string
{
    case Decision = 'decision';
    case Choice = 'choice';
    case Schedule = 'schedule';
    case Election = 'election';
    case Ranking = 'ranking';

    public function label(): string
    {
        return 'poll.kind.'.$this->value;
    }

    public function icon(): string
    {
        return match ($this) {
            self::Decision => 'lucide:vote',
            self::Choice => 'lucide:list-checks',
            self::Schedule => 'lucide:calendar-search',
            self::Election => 'lucide:user-check',
            self::Ranking => 'lucide:list-ordered',
        };
    }
}
