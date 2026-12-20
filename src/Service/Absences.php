<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Message;
use App\Entity\Organization;
use App\Entity\User;
use App\Enum\MessageEventType;
use Symfony\Component\Clock\ClockInterface;

/**
 * "Ich bin bis … abwesend": while a member is away, new assignments in the organization go to the deputy.
 */
final readonly class Absences
{
    public function __construct(private ClockInterface $clock)
    {
    }

    public function isAway(User $user): bool
    {
        return $user->isAway(\DateTimeImmutable::createFromInterface($this->clock->now()));
    }

    /**
     * Who takes an assignment for the user in the organization: the deputy if the user is away and the deputy
     * is a member who is not away, otherwise the user.
     */
    public function standIn(User $user, Organization $organization): User
    {
        if (!$this->isAway($user)) {
            return $user;
        }
        $deputy = $organization->findMembership($user)?->getDeputy();

        return null !== $deputy && null !== $organization->getMembership($deputy) && !$this->isAway($deputy) ? $deputy : $user;
    }

    /**
     * Assigns the message to the user or, while away, to the deputy (logged in the history).
     *
     * @return User the person now assigned
     */
    public function assign(Message $message, User $user, ?User $actor, bool $log = true): User
    {
        $organization = $message->getMailAccount()?->getOrganization() ?? $message->getOrganization();
        $assignee = null !== $organization ? $this->standIn($user, $organization) : $user;
        if ($message->isAssignedTo($assignee)) {
            return $assignee;
        }
        $message->addAssignee($assignee);
        if ($assignee !== $user) {
            $message->log(MessageEventType::Deputy, $actor, $user->getName());
        }
        if ($log) {
            $message->log(MessageEventType::Assigned, $actor, $assignee->getName());
        }

        return $assignee;
    }
}
