<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Decision: yes/no/abstain; choice: free options (single or multiple); schedule: date finding (yes/maybe/no per slot);
 * election: candidates for one or more seats (plus abstention); ranking: options put in order (points like a Borda count);
 * signup ("Wer macht mit?"): sign up for tasks or shifts, optionally with a maximum per option; points: distribute a budget
 * of points across the options (dot voting).
 */
enum PollKind: string
{
    case Decision = 'decision';
    case Choice = 'choice';
    case Schedule = 'schedule';
    case Election = 'election';
    case Ranking = 'ranking';
    case Signup = 'signup';
    case Points = 'points';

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
            self::Signup => 'lucide:hand-helping',
            self::Points => 'lucide:coins',
        };
    }
}
