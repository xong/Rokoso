<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Community\CommunityContext;
use App\Entity\CommunityCategory;
use App\Entity\CommunityMember;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\ForumBoard;
use App\Entity\ForumPost;
use App\Entity\ForumTopic;
use App\Entity\Organization;
use App\Entity\PublicSettings;
use App\Entity\User;
use App\Enum\CommunityAccess;
use App\Enum\OrganizationRole;
use App\Tests\AppTestCase;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Taking the internal forum over into the forum of the public page: internal categories only for members, old links redirect.
 */
final class ForumMergeTest extends AppTestCase
{
    private User $admin;
    private User $member;
    private Organization $org;
    private ForumTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(CacheItemPoolInterface::class)->clear();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->member = $this->createUser('bert@example.org', 'Bert Beispiel');
        $this->org = $this->createOrganization($this->admin);
        $this->org->addMember($this->member, OrganizationRole::Member);
        $board = new ForumBoard($this->org, $this->admin)->setName('Vorstand');
        $sub = new ForumBoard($this->org, $this->admin, $board)->setName('Finanzen');
        $this->topic = new ForumTopic($sub, $this->admin)->setTitle('Haushalt 2027');
        $this->topic->addPost(new ForumPost($this->topic, $this->admin)->setBody('Entwurf anbei.'));
        $this->topic->addPost(new ForumPost($this->topic, $this->member)->setBody('Sieht gut aus.'));
        $this->em()->persist($board);
        $this->em()->persist($sub);
        $this->em()->persist($this->topic);
        // forum not public: the internal categories still work for the members
        $this->em()->persist((new PublicSettings($this->org))->setSlug('sev-test')->setInfoEnabled(true));
        $this->em()->flush();
    }

    public function testAdminMergesAndOnlyMembersReadTheInternalCategories(): void
    {
        $this->login($this->admin);
        $this->client->request('GET', '/forum');
        self::assertSelectorExists('a[href="/forum/merge/'.$this->org->getId().'"]');
        $this->client->request('GET', '/forum/merge/'.$this->org->getId());
        self::assertSelectorTextContains('main', 'Neue Forenprofile');
        $this->client->submitForm('Jetzt übernehmen');
        self::assertResponseRedirects('/p/sev-test/forum');

        $this->em()->clear();
        $category = $this->em()->getRepository(CommunityCategory::class)->findOneBy(['slug' => 'vorstand-finanzen']);
        self::assertNotNull($category);
        self::assertSame(CommunityAccess::Organization, $category->getAccess());
        self::assertSame('Vorstand – Finanzen', $category->getName());
        $topic = $this->em()->getRepository(CommunityTopic::class)->findOneBy(['legacyTopicId' => $this->topic->getId()]);
        self::assertNotNull($topic);
        self::assertSame(2, $topic->getPostCount());
        $posts = $this->em()->getRepository(CommunityPost::class)->findBy(['topic' => $topic], ['number' => 'ASC']);
        self::assertSame(['Entwurf anbei.', 'Sieht gut aus.'], array_map(static fn (CommunityPost $p): string => $p->getBody(), $posts));
        self::assertSame('bert@example.org', $posts[1]->getAuthor()?->getUser()->getEmail());
        self::assertSame(2, $this->em()->getRepository(CommunityMember::class)->count([]));

        // old links redirect, the internal forum list sends members to the forum
        $this->client->request('GET', '/forum/topic/'.$this->topic->getId());
        self::assertResponseRedirects('/p/sev-test/forum/t/'.$topic->getId());
        $this->login($this->member);
        $this->client->request('GET', '/forum');
        self::assertResponseRedirects('/p/sev-test/forum');
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Sieht gut aus.');

        // outsiders: a forum profile is not enough
        $outsider = $this->createUser('olga@example.org', 'Olga Außen');
        $settings = $this->em()->getRepository(PublicSettings::class)->findOneBy(['slug' => 'sev-test']);
        self::assertNotNull($settings);
        $settings->setForumEnabled(true);
        $this->em()->flush();
        self::getContainer()->get(CommunityContext::class)->join($settings, $outsider, 'olga', null);
        $this->em()->flush();
        $this->login($outsider);
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertSelectorTextNotContains('main', 'Haushalt 2027');
    }
}
