<?php

declare(strict_types=1);

namespace App\Organization;

use App\Enum\Feature;

/**
 * Templates for a new organization: which areas fit and which folders it starts with. Only a starting point –
 * everything stays changeable in the settings.
 */
enum OrganizationKind: string
{
    /** City-wide parents' council with the facilities of the city */
    case City = 'city';
    /** Parents' council of one Kita or school */
    case Facility = 'facility';
    /** Small working group or association */
    case Group = 'group';

    public function label(): string
    {
        return 'organization.kind.'.$this->value;
    }

    public function help(): string
    {
        return 'organization.kind.'.$this->value.'_help';
    }

    public function icon(): string
    {
        return match ($this) {
            self::City => 'lucide:landmark',
            self::Facility => 'lucide:school',
            self::Group => 'lucide:users-round',
        };
    }

    /** @return list<Feature> */
    public function features(): array
    {
        $all = array_filter(Feature::cases(), static fn (Feature $f): bool => Feature::Agents !== $f);

        return match ($this) {
            self::City => $all,
            self::Facility => array_values(array_filter($all, static fn (Feature $f): bool => !\in_array($f, [Feature::Facilities, Feature::Projects, Feature::Surveys], true))),
            self::Group => [Feature::Mail, Feature::Forum, Feature::Calendar, Feature::Tasks, Feature::Polls, Feature::Files, Feature::Contacts],
        };
    }

    /**
     * Folders to start with (translation keys).
     *
     * @return list<string>
     */
    public function folders(): array
    {
        return match ($this) {
            self::City => ['organization.kind.folder.minutes', 'organization.kind.folder.rules', 'organization.kind.folder.facilities', 'organization.kind.folder.templates'],
            self::Facility => ['organization.kind.folder.minutes', 'organization.kind.folder.rules', 'organization.kind.folder.templates'],
            self::Group => ['organization.kind.folder.shared'],
        };
    }
}
