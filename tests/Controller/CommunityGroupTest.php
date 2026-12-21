<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Community\CommunityContext;
use App\Community\CommunityGroups;
use App\Community\CommunityPosting;
use App\Entity\CommunityCategory;
use App\Entity\CommunityGroup;
use App\Entity\CommunityGroupMember;
use App\Entity\CommunityMember;
use App\Entity\CommunityNotification;
use App\Entity\CommunityTopic;
use App\Entity\Organization;
use App\Entity\PublicSettings;
use App\Entity\PushSubscription;
use App\Entity\User;
use App\Enum\CommunityAccess;
use App\Enum\CommunityGroupVisibility;
use App\Enum\OrganizationRole;
use App\Notification\NotificationCenter;
use App\Notification\PushGateway;
use App\Participation\PublicGuard;
use App\Repository\CommunityGroupRepository;
use App\Security\AccountDeleter;
use App\Service\RetentionCleaner;
use App\Tests\AppTestCase;
use App\Tests\Fake\FakePushGateway;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Closed groups of the public forum (instead of messenger groups) and the entry for parents without an organization:
 * who reads a group, invitation links, leadership, push, overview of several forums.
 */
final class CommunityGroupTest extends AppTestCase
{
    private User $admin;
    private Organization $org;
    private PublicSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(CacheItemPoolInterface::class)->clear();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->org = $this->createOrganization($this->admin);
        $this->settings = (new PublicSettings($this->org))->setSlug('sev-test')->setForumEnabled(true);
        $this->em()->persist($this->settings);
        $this->em()->persist((new CommunityCategory($this->org))->setName('Allgemein')->setSlug('allgemein'));
        // with several categories the lists show the category switch (also on the group pages)
        $this->em()->persist((new CommunityCategory($this->org))->setName('Schulweg')->setSlug('schulweg')->setPosition(1));
        $this->em()->flush();
    }

    private function member(User $user, string $username, bool $trusted = true, ?PublicSettings $settings = null): CommunityMember
    {
        $member = self::getContainer()->get(CommunityContext::class)->join($settings ?? $this->settings, $user, $username, null);
        $member->setTrustLevel($trusted ? 1 : 0);
        $this->em()->flush();

        return $member;
    }

    private function group(CommunityMember $owner, string $name = 'Klasse 5b', CommunityGroupVisibility $visibility = CommunityGroupVisibility::Hidden): CommunityGroup
    {
        $viewer = self::getContainer()->get(CommunityContext::class)->viewerFor($this->settings, $owner->getUser(), $owner);

        return self::getContainer()->get(CommunityGroups::class)->create($viewer, $name, 'Eltern der 5b', $visibility, false);
    }

    private function topic(CommunityMember $author, CommunityCategory $category, string $title): CommunityTopic
    {
        $viewer = self::getContainer()->get(CommunityContext::class)->viewerFor($this->settings, $author->getUser(), $author);
        $topic = (new CommunityTopic($category, $author))->setTitle($title);
        self::getContainer()->get(CommunityPosting::class)->createTopic($viewer, $topic, 'Wer bringt am Freitag Kuchen mit?');

        return $topic;
    }

    private function freshGroup(CommunityGroup $group): CommunityGroup
    {
        $this->em()->clear();
        $fresh = $this->em()->find(CommunityGroup::class, $group->getId());
        self::assertNotNull($fresh);

        return $fresh;
    }

    public function testMembersCreateGroupsThatOnlyMembersRead(): void
    {
        $mama = $this->createUser('mama@example.org', 'Mia Mama');
        $papa = $this->createUser('papa@example.org', 'Paul Papa');
        $this->member($mama, 'mia');
        $this->member($papa, 'paul');

        $this->login($mama);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/gruppen/neu');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Gruppe anlegen')->form([
            'group[name]' => 'Klasse 5b',
            'group[description]' => 'Eltern der 5b',
        ]));
        self::assertResponseRedirects();
        $category = $this->em()->getRepository(CommunityCategory::class)->findOneBy(['name' => 'Klasse 5b']);
        self::assertNotNull($category);
        self::assertSame(CommunityAccess::Group, $category->getAccess());
        $group = self::getContainer()->get(CommunityGroupRepository::class)->findForCategory($category);
        self::assertNotNull($group);
        self::assertFalse($group->isListed());
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Klasse 5b');
        self::assertSelectorExists('a[href="/p/sev-test/forum/thema/neu?kategorie='.$category->getSlug().'"]');

        // the general "Neues Thema" offers no groups: topics in a group start in the group
        $this->client->request('GET', '/p/sev-test/forum/thema/neu');
        self::assertSelectorNotExists('select[name="topic[category]"] option[value="'.$category->getId().'"]');

        $crawler = $this->client->request('GET', '/p/sev-test/forum/thema/neu', ['kategorie' => $category->getSlug()]);
        self::assertAnySelectorTextContains('main form p', 'In der Gruppe Klasse 5b');
        $this->client->submit($crawler->selectButton('Thema eröffnen')->form([
            'topic[title]' => 'Kuchen für das Sommerfest',
            'topic[body]' => 'Wer bringt am Freitag Kuchen mit?',
        ]));
        self::assertResponseRedirects();
        $topic = $this->em()->getRepository(CommunityTopic::class)->findOneBy(['title' => 'Kuchen für das Sommerfest']);
        self::assertNotNull($topic);
        self::assertSame($category->getId(), $topic->getCategory()->getId());
        self::assertFalse($topic->isPending());
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Nur für Gruppenmitglieder');

        // another parent: neither the group nor its topics
        $this->login($papa);
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertSelectorTextNotContains('main', 'Kuchen für das Sommerfest');
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/p/sev-test/forum/c/'.$category->getSlug());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/p/sev-test/forum/gruppen/'.$group->getId());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/p/sev-test/forum/suche', ['q' => 'Kuchen']);
        self::assertSelectorTextNotContains('main', 'Sommerfest');
        $this->client->request('GET', '/p/sev-test/forum/gruppen');
        self::assertSelectorTextNotContains('main', 'Klasse 5b');

        // the administration (forum moderation) sees the group, but not what is written there
        $this->login($this->admin);
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertSelectorTextNotContains('main', 'Kuchen für das Sommerfest');
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/p/sev-test/forum/gruppen');
        self::assertSelectorTextContains('main', 'Klasse 5b');
        $this->client->request('GET', '/p/sev-test/forum/gruppen/'.$group->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('main', 'Kuchen');

        // guests neither
        $this->client->restart();
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertSelectorTextNotContains('main', 'Kuchen für das Sommerfest');
    }

    public function testInvitationLinkLeadsThroughSignUpIntoTheGroup(): void
    {
        $owner = $this->member($this->createUser('mama@example.org', 'Mia Mama'), 'mia');
        $group = $this->group($owner);
        $this->settings->setForumSignup(false);
        $this->em()->flush();

        $this->login($owner->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/gruppen/'.$group->getId());
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Link erstellen')->form(['group_invite[days]' => '7']);
        $approval = $form['group_invite[approval]'];
        self::assertInstanceOf(ChoiceFormField::class, $approval);
        $approval->untick();
        $this->client->submit($form);
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        $link = (string) $crawler->filter('#group-new-link')->attr('value');
        self::assertStringContainsString('/p/sev-test/forum/gruppen/einladung/', $link);
        $path = (string) parse_url($link, \PHP_URL_PATH);

        // a new parent opens the link; the forum is closed for sign-ups, but the invitation opens it
        $this->client->restart();
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Klasse 5b');
        $crawler = $this->client->request('GET', '/p/sev-test/forum/registrieren');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Registrieren')->form();
        $data = array_replace_recursive($form->getPhpValues(), ['signup' => [
            'email' => 'neu@example.org', 'username' => 'nora', 'name' => '', 'consent' => '1', 'adult' => '1',
        ]]);
        $data['signup'][PublicGuard::STAMP] = self::getContainer()->get(PublicGuard::class)->stamp(time() - 30);
        $this->client->request('POST', $form->getUri(), $data);
        self::assertResponseRedirects('/p/sev-test/forum/link-verschickt/registrieren');
        $link = $this->linkFromLastMail('/p/sev-test/forum/link/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Fast geschafft');

        $crawler = $this->client->request('GET', $link);
        $this->client->submit($crawler->selectButton('Anmeldung abschließen')->form());
        self::assertResponseRedirects($path);
        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Der Gruppe beitreten')->form());
        self::assertResponseRedirects('/p/sev-test/forum/c/'.$group->getCategory()->getSlug());

        $group = $this->freshGroup($group);
        self::assertSame(2, $group->getMemberCount());
        $nora = $this->em()->getRepository(CommunityMember::class)->findOneBy(['username' => 'nora']);
        self::assertNotNull($nora);
        $membership = self::getContainer()->get(CommunityGroupRepository::class)->membership($group, $nora);
        self::assertNotNull($membership);
        self::assertTrue($membership->isActive());

        // a parent without an organization lands in the forum instead of the app
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/p/sev-test/forum');
        $this->client->request('GET', '/mail');
        self::assertResponseRedirects('/foren');
        $this->client->request('GET', '/foren');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'SEV Musterstadt');
    }

    public function testInvalidInvitationAndApprovalByTheLeadership(): void
    {
        $owner = $this->member($this->createUser('mama@example.org', 'Mia Mama'), 'mia');
        $group = $this->group($owner, 'Abschlussfeier', CommunityGroupVisibility::Listed);
        $papa = $this->member($this->createUser('papa@example.org', 'Paul Papa'), 'paul', false);

        $this->login($papa->getUser());
        $this->client->request('GET', '/p/sev-test/forum/gruppen/einladung/'.str_repeat('a', 32));
        self::assertResponseStatusCodeSame(404);

        // listed groups can be asked to join; the leadership confirms
        $crawler = $this->client->request('GET', '/p/sev-test/forum/gruppen');
        self::assertSelectorTextContains('main', 'Abschlussfeier');
        $this->client->submit($crawler->selectButton('Beitritt anfragen')->form());
        self::assertResponseRedirects('/p/sev-test/forum/gruppen/'.$group->getId());
        $category = $group->getCategory();
        $this->client->request('GET', '/p/sev-test/forum/c/'.$category->getSlug());
        self::assertResponseStatusCodeSame(404);

        $this->login($owner->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/gruppen/'.$group->getId());
        self::assertSelectorTextContains('main', 'Offene Anfragen');
        $this->client->submit($crawler->selectButton('Aufnehmen')->form());
        self::assertSame(2, $this->freshGroup($group)->getMemberCount());

        // posts of new members are not reviewed in groups
        $papa = $this->em()->find(CommunityMember::class, $papa->getId());
        $category = $this->em()->find(CommunityCategory::class, $category->getId());
        self::assertNotNull($papa);
        self::assertNotNull($category);
        self::assertFalse($this->topic($papa, $category, 'Wer hilft beim Aufbau?')->isPending());

        // the last leader cannot leave while others remain
        $crawler = $this->client->request('GET', '/p/sev-test/forum/gruppen/'.$group->getId());
        $this->client->submit($crawler->filter('form[action$="/verlassen"]')->form());
        self::assertResponseRedirects('/p/sev-test/forum/gruppen/'.$group->getId());
        self::assertSame(2, $this->freshGroup($group)->getMemberCount());

        // leaving deletes the notifications of the group
        $this->login($papa->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/gruppen/'.$group->getId());
        $this->client->submit($crawler->filter('form[action$="/verlassen"]')->form());
        self::assertResponseRedirects('/p/sev-test/forum/gruppen');
        self::assertSame(1, $this->freshGroup($group)->getMemberCount());
        self::assertSame(0, $this->em()->getRepository(CommunityNotification::class)->count(['member' => $papa->getId()]));
    }

    public function testRepliesInGroupsArePushedWithoutContent(): void
    {
        $mama = $this->createUser('mama@example.org', 'Mia Mama');
        $owner = $this->member($mama, 'mia');
        $group = $this->group($owner);
        $papa = $this->member($this->createUser('papa@example.org', 'Paul Papa'), 'paul');
        self::getContainer()->get(CommunityGroups::class)->join($group, $papa, false);
        $this->em()->persist(new PushSubscription($mama, 'https://push.example.org/mia', 'p256dh', 'auth'));
        $this->em()->flush();

        $topic = $this->topic($owner, $group->getCategory(), 'Elternabend Klasse 5b');
        $viewer = self::getContainer()->get(CommunityContext::class)->viewerFor($this->settings, $papa->getUser(), $papa);
        self::getContainer()->get(CommunityPosting::class)->reply($viewer, $topic, 'Ich komme mit!', null);
        self::getContainer()->get(NotificationCenter::class)->deliverPending();

        $gateway = self::getContainer()->get(PushGateway::class);
        self::assertInstanceOf(FakePushGateway::class, $gateway);
        self::assertSame(['Klasse 5b'], $gateway->titlesFor((int) $mama->getId()));
        $payload = $gateway->sent[0]['payload'];
        self::assertStringNotContainsString('Elternabend', (string) json_encode($payload));
        self::assertStringContainsString('/p/sev-test/forum/t/'.$topic->getId(), (string) $payload['url']);
    }

    public function testOverviewForSeveralOrganizationsAndForums(): void
    {
        $user = $this->createUser('mehrfach@example.org', 'Max Mehrfach');
        $this->org->addMember($user, OrganizationRole::Member);
        $other = $this->createOrganization($this->admin, 'Kreiselternrat');
        $other->addMember($user, OrganizationRole::Member);
        $otherSettings = (new PublicSettings($other))->setSlug('ker')->setForumEnabled(true);
        $this->em()->persist($otherSettings);
        $this->em()->persist((new CommunityCategory($other))->setName('Allgemein')->setSlug('allgemein'));
        $this->em()->flush();
        $this->member($user, 'max');
        $this->member($user, 'max', true, $otherSettings);

        $this->login($user);
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Öffentliche Foren');
        self::assertSelectorExists('nav[aria-label="Nach Organisation filtern"] a[href="/?org='.$other->getId().'"]');

        // the chosen organization is remembered on this device
        $this->client->request('GET', '/', ['org' => (string) $other->getId()]);
        self::assertResponseIsSuccessful();
        self::assertResponseHasCookie('today_org');
        self::assertSelectorTextContains('nav[aria-label="Nach Organisation filtern"] [aria-current="page"]', 'Kreiselternrat');

        $this->client->request('GET', '/foren');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Kreiselternrat');
        self::assertSelectorTextContains('main', 'SEV Musterstadt');

        // in the forum the account menu switches to the other forum
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertSelectorExists('a[href="/p/ker/forum"]');
    }

    public function testArchivedGroupsAreDeletedAfterAYearAndAccountDeletionLeavesGroups(): void
    {
        $owner = $this->member($this->createUser('mama@example.org', 'Mia Mama'), 'mia');
        $papaUser = $this->createUser('papa@example.org', 'Paul Papa');
        $papa = $this->member($papaUser, 'paul');
        $group = $this->group($owner);
        self::getContainer()->get(CommunityGroups::class)->join($group, $papa, false);
        self::assertSame(2, $group->getMemberCount());

        self::getContainer()->get(AccountDeleter::class)->delete($papaUser, $papaUser);
        self::assertSame(1, $this->freshGroup($group)->getMemberCount());
        self::assertSame(1, $this->em()->getRepository(CommunityGroupMember::class)->count([]));

        $group = $this->freshGroup($group);
        $group->setArchived(true);
        $this->em()->flush();
        self::getContainer()->get(RetentionCleaner::class)->clean();
        self::assertNotNull($this->em()->find(CommunityGroup::class, $group->getId()));

        $this->em()->getConnection()->executeStatement('UPDATE community_group SET archived_at = :at', ['at' => new \DateTimeImmutable('-13 months')->format('Y-m-d H:i:s')]);
        $result = self::getContainer()->get(RetentionCleaner::class)->clean();
        self::assertSame(1, $result['groups']);
        $this->em()->clear();
        self::assertSame(0, $this->em()->getRepository(CommunityGroup::class)->count([]));
        self::assertNull($this->em()->getRepository(CommunityCategory::class)->findOneBy(['name' => 'Klasse 5b']));
    }
}
