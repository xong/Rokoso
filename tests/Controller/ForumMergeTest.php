<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Community\CommunityContext;
use App\Community\InternalForumMerger;
use App\Entity\CalendarItem;
use App\Entity\CommunityBookmark;
use App\Entity\CommunityCategory;
use App\Entity\CommunityMember;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\CommunityTopicUser;
use App\Entity\ForumBoard;
use App\Entity\ForumPost;
use App\Entity\ForumTopic;
use App\Entity\Organization;
use App\Entity\Poll;
use App\Entity\Project;
use App\Entity\PublicSettings;
use App\Entity\ShelfItem;
use App\Entity\User;
use App\Entity\Watch;
use App\Enum\CalendarItemType;
use App\Enum\CommunityAccess;
use App\Enum\CommunityWatch;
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

    public function testComposeOpensANewInternalTopicWithCategoriesGroupedByReaders(): void
    {
        self::getContainer()->get(InternalForumMerger::class)->merge($this->org);
        $settings = $this->em()->getRepository(PublicSettings::class)->findOneBy(['slug' => 'sev-test']);
        self::assertNotNull($settings);
        $settings->setForumEnabled(true);
        $this->em()->persist((new CommunityCategory($this->org))->setName('Allgemein')->setSlug('allgemein')->setPosition(1));
        $this->em()->flush();

        $this->login($this->member);
        // "Verfassen → Forenthema" no longer ends at "no areas"
        $this->client->request('GET', '/forum/topic/new');
        self::assertResponseRedirects('/p/sev-test/forum/thema/neu?intern=1');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        // internal categories first, in their own group, apart from what parents read
        self::assertSelectorTextContains('select[name="topic[category]"] optgroup:first-of-type', 'Vorstand – Finanzen');
        self::assertSame('Intern – nur Mitglieder der Organisation', $this->client->getCrawler()->filter('select[name="topic[category]"] optgroup')->first()->attr('label'));
        self::assertSelectorTextContains('select[name="topic[category]"] optgroup:last-of-type', 'Allgemein');

        $category = $this->em()->getRepository(CommunityCategory::class)->findOneBy(['slug' => 'vorstand-finanzen']);
        self::assertNotNull($category);
        $this->client->submitForm('Thema eröffnen', [
            'topic[title]' => 'Termin Kassenprüfung',
            'topic[category]' => (string) $category->getId(),
            'topic[body]' => 'Wer kann am Dienstag?',
        ]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertAnySelectorTextContains('main .badge', 'Für Mitglieder der Organisation');

        // no new areas in an organization whose internal forum moved
        $this->client->request('GET', '/forum/board/new');
        self::assertResponseRedirects('/forum');
    }

    public function testInternalForumWithoutAreasGetsAnInternalCategory(): void
    {
        $owner = $this->createUser('lea@example.org', 'Lea Leer');
        $org = $this->createOrganization($owner, 'Elternrat Leer');
        $this->em()->persist((new PublicSettings($org))->setSlug('leer'));
        $this->em()->flush();

        $result = self::getContainer()->get(InternalForumMerger::class)->merge($org);
        self::assertSame(1, $result['categories']);
        $category = $this->em()->getRepository(CommunityCategory::class)->findOneBy(['organization' => $org]);
        self::assertNotNull($category);
        self::assertSame('Intern', $category->getName());
        self::assertSame(CommunityAccess::Organization, $category->getAccess());

        // the only internal category is chosen right away
        $this->login($owner);
        $this->client->request('GET', '/forum/topic/new');
        self::assertResponseRedirects('/p/leer/forum/thema/neu?intern=1');
        $this->client->followRedirect();
        self::assertSelectorExists('select[name="topic[category]"] option[value="'.$category->getId().'"][selected]');
    }

    public function testPollsTasksProjectsWatchesAndShelfMoveAlong(): void
    {
        $project = (new Project($this->admin))->setName('Haushalt')->setOrganization($this->org);
        $this->em()->persist($project);
        $this->topic->setProject($project);
        $poll = (new Poll($this->org, $this->admin))->setTitle('Haushalt beschließen')->setTopic($this->topic);
        $task = (new CalendarItem($this->admin))->setType(CalendarItemType::Task)->setTitle('Kassenprüfung')
            ->setOrganization($this->org)->setSourceTopic($this->topic);
        $this->em()->persist($poll);
        $this->em()->persist($task);
        $this->em()->persist(new Watch($this->member, $this->topic));
        $this->em()->persist(ShelfItem::for($this->member, $this->topic));
        $this->em()->flush();

        $this->login($this->admin);
        $this->client->request('GET', '/forum/merge/'.$this->org->getId());
        $this->client->submitForm('Jetzt übernehmen');
        self::assertResponseRedirects('/p/sev-test/forum');

        $this->em()->clear();
        $topic = $this->em()->getRepository(CommunityTopic::class)->findOneBy(['legacyTopicId' => $this->topic->getId()]);
        self::assertNotNull($topic);
        self::assertSame($project->getId(), $topic->getProject()?->getId());
        self::assertSame($topic->getId(), $this->em()->find(Poll::class, $poll->getId())?->getCommunityTopic()?->getId());
        self::assertSame($topic->getId(), $this->em()->find(CalendarItem::class, $task->getId())?->getSourceCommunityTopic()?->getId());
        $states = $this->em()->getRepository(CommunityTopicUser::class)->findBy(['topic' => $topic]);
        $watching = array_filter($states, static fn (CommunityTopicUser $s): bool => CommunityWatch::Watching === $s->getLevel());
        self::assertCount(1, $watching);
        self::assertSame(1, $this->em()->getRepository(CommunityBookmark::class)->count([]));
        self::assertSame(0, $this->em()->getRepository(Watch::class)->count(['topic' => $this->topic->getId()]));
        self::assertSame(0, $this->em()->getRepository(ShelfItem::class)->count([]));

        // members see the internal tools on the topic, the project lists it
        $this->login($this->member);
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/polls/new?community_topic='.$topic->getId().'"]');
        self::assertSelectorExists('a[href^="/calendar/new"][href*="community_topic='.$topic->getId().'"]');
        self::assertSelectorTextContains('main', 'Haushalt beschließen');
        $this->client->request('GET', '/polls/new?community_topic='.$topic->getId());
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('poll_form[title]', 'Haushalt 2027');
        $this->client->request('GET', '/projects/'.$project->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/p/sev-test/forum/t/'.$topic->getId().'"]');

        // another project of the organization can be set on the topic
        $admin = $this->em()->find(User::class, $this->admin->getId());
        $org = $this->em()->find(Organization::class, $this->org->getId());
        self::assertNotNull($admin);
        $other = (new Project($admin))->setName('Schulweg')->setOrganization($org);
        $this->em()->persist($other);
        $this->em()->flush();
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $this->client->submitForm('community-topic-project', ['project' => (string) $other->getId()]);
        self::assertResponseRedirects();
        $this->em()->clear();
        self::assertSame($other->getId(), $this->em()->find(CommunityTopic::class, $topic->getId())?->getProject()?->getId());
    }
}
