<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\CommunityTopic;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Internal topics of the forum (categories only for members of the organization, e.g. the former internal forum):
 * full members link polls, tasks and projects to them, like topics of the internal forum before.
 *
 * @extends Voter<string, CommunityTopic>
 */
final class CommunityTopicVoter extends Voter
{
    public const string INTERNAL = 'COMMUNITY_TOPIC_INTERNAL';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::INTERNAL === $attribute && $subject instanceof CommunityTopic;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $subject->isInternal() && !$subject->isDeleted()
            && null !== $subject->getOrganization()->getMembership($user);
    }
}
