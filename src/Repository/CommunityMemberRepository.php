<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CommunityConversation;
use App\Entity\CommunityConversationMember;
use App\Entity\CommunityGroup;
use App\Entity\CommunityMember;
use App\Entity\CommunityTopic;
use App\Entity\Organization;
use App\Entity\User;
use App\Service\ImageUploader;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CommunityMember>
 */
class CommunityMemberRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ImageUploader $images)
    {
        parent::__construct($registry, CommunityMember::class);
    }

    public function findForUser(Organization $organization, User $user): ?CommunityMember
    {
        return $this->findOneBy(['organization' => $organization, 'user' => $user, 'deletedAt' => null]);
    }

    /**
     * Active forum profiles of an account in all organizations.
     *
     * @return list<CommunityMember>
     */
    public function findAllForUser(User $user): array
    {
        return $this->findBy(['user' => $user, 'deletedAt' => null], ['id' => 'ASC']);
    }

    /**
     * Leaves the forum: private data (bookmarks, notifications, read state) goes, posts stay
     * under an anonymous name (not flushed).
     */
    public function anonymize(CommunityMember $member): void
    {
        $em = $this->getEntityManager();
        /** @var list<CommunityGroup> $groups closed groups lose the member (their posts stay) */
        $groups = $em->createQuery('SELECT g FROM App\Entity\CommunityGroup g JOIN App\Entity\CommunityGroupMember gm ON gm.group = g WHERE gm.member = :member')
            ->setParameter('member', $member)->getResult();
        foreach (['CommunityBookmark', 'CommunityNotification', 'CommunityTopicUser', 'CommunityGroupMember'] as $entity) {
            $em->createQuery('DELETE FROM App\Entity\\'.$entity.' x WHERE x.member = :member')->setParameter('member', $member)->execute();
        }
        // private conversations: the profile leaves them (its messages stay without a name, like posts);
        // conversations nobody is left in are deleted
        /** @var list<CommunityConversationMember> $participations */
        $participations = $em->getRepository(CommunityConversationMember::class)->findBy(['member' => $member]);
        $conversations = $em->getRepository(CommunityConversation::class);
        foreach ($participations as $participation) {
            $participation->leave();
            $conversations->removeIfAbandoned($participation->getConversation());
        }
        $this->images->remove($member->getAvatar());
        $member->anonymize();
        foreach ($groups as $group) {
            $em->getRepository(CommunityGroup::class)->refreshCount($group);
        }
    }

    public function findByUsername(Organization $organization, string $username): ?CommunityMember
    {
        return $this->findOneBy(['organization' => $organization, 'username' => mb_strtolower($username)]);
    }

    /**
     * Members with one of the user names (for @-mentions).
     *
     * @param list<string> $usernames
     *
     * @return list<CommunityMember>
     */
    public function findByUsernames(Organization $organization, array $usernames): array
    {
        if ([] === $usernames) {
            return [];
        }

        /* @var list<CommunityMember> */
        return $this->createQueryBuilder('m')
            ->andWhere('m.organization = :organization')
            ->andWhere('m.username IN (:names)')
            ->andWhere('m.deletedAt IS NULL')
            ->setParameter('organization', $organization)
            ->setParameter('names', array_map(mb_strtolower(...), $usernames))
            ->getQuery()->getResult();
    }

    /**
     * Moderation list: search by user name, name or email, newest first.
     *
     * @return list<CommunityMember>
     */
    public function search(Organization $organization, string $query, int $limit = 100): array
    {
        $qb = $this->createQueryBuilder('m')
            ->addSelect('u')
            ->join('m.user', 'u')
            ->andWhere('m.organization = :organization')
            ->andWhere('m.deletedAt IS NULL')
            ->setParameter('organization', $organization)
            ->orderBy('m.createdAt', \SortDirection::Descending)
            ->setMaxResults($limit);
        if ('' !== trim($query)) {
            $qb->andWhere('m.username LIKE :q OR m.name LIKE :q OR u.email LIKE :q')
                ->setParameter('q', '%'.addcslashes(trim($query), '%_').'%');
        }

        /* @var list<CommunityMember> */
        return $qb->getQuery()->getResult();
    }

    /**
     * User names for the @-autocomplete: participants of the topic first, then recently active members.
     *
     * @return list<string>
     */
    public function mentionNames(Organization $organization, ?CommunityTopic $topic, int $limit = 200): array
    {
        $names = [];
        if (null !== $topic) {
            $names = $this->getEntityManager()->createQuery(
                'SELECT DISTINCT m.username FROM App\Entity\CommunityPost p JOIN p.author m WHERE p.topic = :topic AND m.deletedAt IS NULL',
            )->setParameter('topic', $topic)->getSingleColumnResult();
        }
        $recent = $this->createQueryBuilder('m')
            ->select('m.username')
            ->andWhere('m.organization = :organization')
            ->andWhere('m.deletedAt IS NULL')
            ->setParameter('organization', $organization)
            ->orderBy('m.lastSeenAt', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()->getSingleColumnResult();

        /* @var list<string> */
        return array_values(array_unique([...$names, ...$recent]));
    }
}
