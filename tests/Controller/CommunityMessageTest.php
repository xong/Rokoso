<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Community\CommunityContext;
use App\Community\CommunityGroups;
use App\Entity\CommunityCategory;
use App\Entity\CommunityConversation;
use App\Entity\CommunityConversationMember;
use App\Entity\CommunityMember;
use App\Entity\CommunityMessage;
use App\Entity\Organization;
use App\Entity\PublicSettings;
use App\Entity\PushSubscription;
use App\Entity\User;
use App\Enum\CommunityGroupVisibility;
use App\Enum\NotificationEmail;
use App\Notification\NotificationCenter;
use App\Notification\PushGateway;
use App\Security\AccountDeleter;
use App\Tests\AppTestCase;
use App\Tests\Fake\FakePushGateway;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Private messages of the public forum: who may start a conversation, reading and answering,
 * notifications without content, reporting to the moderation, leaving and deleting the profile.
 */
final class CommunityMessageTest extends AppTestCase
{
    private Organization $org;
    private PublicSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(CacheItemPoolInterface::class)->clear();
        $admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->org = $this->createOrganization($admin);
        $this->settings = (new PublicSettings($this->org))->setSlug('sev-test')->setForumEnabled(true);
        $this->em()->persist($this->settings);
        $this->em()->persist((new CommunityCategory($this->org))->setName('Allgemein')->setSlug('allgemein'));
        $this->em()->flush();
    }

    private function member(string $username, bool $trusted = true): CommunityMember
    {
        $user = $this->createUser($username.'@example.org', ucfirst($username).' Muster');
        $member = self::getContainer()->get(CommunityContext::class)->join($this->settings, $user, $username, null);
        $member->setTrustLevel($trusted ? 1 : 0);
        $this->em()->flush();

        return $member;
    }

    /** Writes a new conversation through the form and returns its id */
    private function start(string $to, string $body, ?string $subject = null): int
    {
        $crawler = $this->client->request('GET', '/p/sev-test/forum/nachrichten/neu?an='.$to);
        self::assertResponseIsSuccessful();
        self::assertSame('@'.$to, $crawler->filter('#community_message_recipients')->attr('value'));
        $this->client->submitForm('Senden', [
            'community_message[recipients]' => '@'.$to,
            'community_message[subject]' => $subject ?? '',
            'community_message[body]' => $body,
        ]);
        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#/p/sev-test/forum/nachrichten/\d+$#', $location);

        return (int) basename($location);
    }

    private function gateway(): FakePushGateway
    {
        $gateway = self::getContainer()->get(PushGateway::class);
        self::assertInstanceOf(FakePushGateway::class, $gateway);

        return $gateway;
    }

    public function testTrustedMembersStartConversationsTheRecipientReadsAndAnswers(): void
    {
        $mia = $this->member('mia');
        $paul = $this->member('paul');
        $paul->setEmail(NotificationEmail::Instant);
        $this->em()->persist(new PushSubscription($paul->getUser(), 'https://push.example.org/paul', 'p256dh', 'auth'));
        $this->em()->flush();

        $this->login($mia->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/u/paul');
        self::assertCount(1, $crawler->filter('a[href="/p/sev-test/forum/nachrichten/neu?an=paul"]'));
        // the text field gets the rich text editor, which loads its own bundle
        $crawler = $this->client->request('GET', '/p/sev-test/forum/nachrichten/neu?an=paul');
        self::assertCount(1, $crawler->filter('[data-controller~="rich-text"] textarea[data-rich-text-target="input"]'));
        self::assertStringContainsString('build/editor', (string) $crawler->filter('[data-controller~="rich-text"]')->attr('data-rich-text-module-value'));

        $id = $this->start('paul', 'Hallo Paul, hast du die **Liste** für Freitag?', 'Kuchenliste');
        // the notification links to the conversation and contains no text of the message
        self::getContainer()->get(NotificationCenter::class)->deliverPending();
        self::assertSame([$this->org->getName()], $this->gateway()->titlesFor((int) $paul->getUser()->getId()));
        $payload = (string) json_encode($this->gateway()->sent[0]['payload']);
        self::assertStringEndsWith('/p/sev-test/forum/nachrichten/'.$id, (string) $this->gateway()->sent[0]['payload']['url']);
        self::assertStringNotContainsString('Liste', $payload);
        self::assertStringNotContainsString('Kuchenliste', $payload);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailAddressContains($mail, 'To', 'paul@example.org');
        self::assertEmailTextBodyNotContains($mail, 'Freitag');
        self::assertEmailHtmlBodyContains($mail, 'Nachricht lesen');

        // a second message before Paul has read: push again, but no second mail
        $this->client->request('GET', '/p/sev-test/forum/nachrichten/'.$id);
        $this->client->submitForm('Senden', ['community_message[body]' => 'Und bringst du Teller mit?']);
        self::assertResponseRedirects('/p/sev-test/forum/nachrichten/'.$id.'#ende');
        self::assertEmailCount(0);

        $this->login($paul->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum');
        self::assertSelectorTextContains('[data-messages-link]', '1');
        $crawler = $this->client->request('GET', '/p/sev-test/forum/nachrichten');
        self::assertCount(1, $crawler->filter('[data-conversations] li[data-unread]'));
        self::assertSelectorTextContains('[data-conversations]', 'Kuchenliste');
        self::assertSelectorTextContains('[data-conversations]', 'Teller');
        $excerpt = new CommunityMessage(new CommunityConversation($this->org), null, 'Treffen um 5\\*3 Uhr bei @max_m, **bitte** [pünktlich](https://example.org)');
        self::assertSame('Treffen um 53 Uhr bei @max_m, bitte pünktlich', $excerpt->getExcerpt());

        $crawler = $this->client->request('GET', '/p/sev-test/forum/nachrichten/'.$id);
        self::assertSelectorTextContains('[data-messages]', 'Hallo Paul');
        self::assertCount(1, $crawler->filter('[data-messages] strong'));
        self::assertCount(1, $crawler->filter('[data-new-line]'));
        $this->client->submitForm('Senden', ['community_message[body]' => 'Klar, ich bringe beides mit.']);
        self::assertResponseRedirects();
        $crawler = $this->client->request('GET', '/p/sev-test/forum/nachrichten');
        self::assertCount(0, $crawler->filter('[data-conversations] li[data-unread]'));

        // Mia sees the answer as new
        $this->login($mia->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/nachrichten');
        self::assertCount(1, $crawler->filter('[data-conversations] li[data-unread]'));
        self::assertSelectorTextContains('[data-conversations]', 'Klar, ich bringe');
    }

    public function testNewMembersWriteOnlyToModeratorsAndTheirGroups(): void
    {
        $neu = $this->member('neu', trusted: false);
        $paul = $this->member('paul');
        $mod = $this->member('mod');
        $mod->setModerator(true);
        // Anna leads a closed group Neu belongs to
        $anna = $this->member('anna');
        $viewer = self::getContainer()->get(CommunityContext::class)->viewerFor($this->settings, $anna->getUser(), $anna);
        $group = self::getContainer()->get(CommunityGroups::class)->create($viewer, 'Klasse 5b', null, CommunityGroupVisibility::Hidden, false);
        self::getContainer()->get(CommunityGroups::class)->join($group, $neu, false);
        $this->em()->flush();

        $this->login($neu->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/u/paul');
        self::assertCount(0, $crawler->filter('a[href^="/p/sev-test/forum/nachrichten/neu"]'));
        $this->client->request('GET', '/p/sev-test/forum/nachrichten/neu');
        $this->client->submitForm('Senden', ['community_message[recipients]' => '@paul', 'community_message[body]' => 'Hallo!']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=community_message]', 'sobald deine ersten Beiträge freigegeben sind');
        self::assertSame(0, $this->em()->getRepository(CommunityConversation::class)->count([]));

        // the moderation is always reachable
        $this->start('mod', 'Ich habe eine Frage zu den Regeln.');

        // a shared closed group is enough
        $this->start('anna', 'Hallo aus der 5b!');
        self::assertSame(2, $this->em()->getRepository(CommunityConversation::class)->count([]));
    }

    public function testMessagesCanBeSwitchedOffAndOthersCannotOpenConversations(): void
    {
        $mia = $this->member('mia');
        $paul = $this->member('paul');
        $anna = $this->member('anna');

        $this->login($paul->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/einstellungen');
        $form = $crawler->selectButton('Speichern')->form();
        $field = $form['preferences[allowMessages]'];
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->untick();
        $this->client->submit($form);
        $this->em()->clear();
        self::assertFalse($this->em()->find(CommunityMember::class, $paul->getId())?->isAllowMessages());

        $this->login($mia->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/u/paul');
        self::assertCount(0, $crawler->filter('a[href^="/p/sev-test/forum/nachrichten/neu"]'));
        $this->client->request('GET', '/p/sev-test/forum/nachrichten/neu');
        $this->client->submitForm('Senden', ['community_message[recipients]' => '@paul, @gibtsnicht', 'community_message[body]' => 'Hallo!']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=community_message]', '@paul möchte keine privaten Nachrichten bekommen.');

        $id = $this->start('anna', 'Nur für Anna.');
        $this->login($paul->getUser());
        $this->client->request('GET', '/p/sev-test/forum/nachrichten/'.$id);
        self::assertResponseStatusCodeSame(404);
        // also the moderation does not read conversations
        $paul->setModerator(true);
        $this->em()->flush();
        $this->client->request('GET', '/p/sev-test/forum/nachrichten/'.$id);
        self::assertResponseStatusCodeSame(404);
    }

    public function testReportedMessagesReachTheModerationAlone(): void
    {
        $mia = $this->member('mia');
        $paul = $this->member('paul');
        $mod = $this->member('mod');
        $mod->setModerator(true);
        $this->em()->flush();

        $this->login($mia->getUser());
        $id = $this->start('paul', 'Erste harmlose Nachricht.');
        $this->client->request('GET', '/p/sev-test/forum/nachrichten/'.$id);
        $this->client->submitForm('Senden', ['community_message[body]' => 'Eine gemeine Beleidigung.']);

        $this->login($paul->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/nachrichten/'.$id);
        $this->client->submit($crawler->selectButton('Nachricht an die Moderation melden')->last()->form(['reason' => 'Bitte ansehen']));
        self::assertResponseRedirects('/p/sev-test/forum/nachrichten/'.$id);

        $this->login($mod->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/moderation');
        self::assertSelectorTextContains('[data-reported-messages]', 'Eine gemeine Beleidigung.');
        self::assertSelectorTextContains('[data-reported-messages]', 'Bitte ansehen');
        self::assertSelectorTextNotContains('[data-reported-messages]', 'Erste harmlose');
        $this->client->submit($crawler->filter('[data-reported-messages]')->selectButton('Nachricht entfernen')->form());
        self::assertResponseRedirects('/p/sev-test/forum/moderation');

        $this->login($paul->getUser());
        $this->client->request('GET', '/p/sev-test/forum/nachrichten/'.$id);
        self::assertSelectorTextNotContains('[data-messages]', 'Beleidigung');
        self::assertSelectorTextContains('[data-messages]', 'Von der Moderation entfernt.');
        self::assertSelectorTextContains('[data-messages]', 'Erste harmlose');
    }

    public function testLeavingEndsTheConversationAndAbandonedOnesAreRemoved(): void
    {
        $mia = $this->member('mia');
        $paul = $this->member('paul');

        $this->login($mia->getUser());
        $id = $this->start('paul', 'Hallo Paul!');
        $crawler = $this->client->request('GET', '/p/sev-test/forum/nachrichten/'.$id);
        $this->client->submit($crawler->selectButton('Gespräch verlassen')->form());
        self::assertResponseRedirects('/p/sev-test/forum/nachrichten');
        $crawler = $this->client->request('GET', '/p/sev-test/forum/nachrichten');
        self::assertCount(0, $crawler->filter('[data-conversations]'));
        self::assertSame(1, $this->em()->getRepository(CommunityConversation::class)->count([]));

        // Paul is alone now: no answer possible; when he leaves too, the conversation is gone
        $this->login($paul->getUser());
        $crawler = $this->client->request('GET', '/p/sev-test/forum/nachrichten/'.$id);
        self::assertSelectorTextContains('[data-messages]', 'Hallo Paul!');
        self::assertSelectorExists('[data-no-reply]');
        $this->client->submit($crawler->selectButton('Gespräch verlassen')->form());
        self::assertSame(0, $this->em()->getRepository(CommunityConversation::class)->count([]));
        self::assertSame(0, $this->em()->getRepository(CommunityMessage::class)->count([]));
    }

    public function testDeletedProfilesLeaveTheirConversations(): void
    {
        $mia = $this->member('mia');
        $paul = $this->member('paul');
        $this->login($mia->getUser());
        $id = $this->start('paul', 'Hallo Paul!');

        // the messages stay without a name, Paul can no longer answer
        $user = $this->em()->find(User::class, $mia->getUser()->getId());
        self::assertNotNull($user);
        self::getContainer()->get(AccountDeleter::class)->delete($user, $user);
        $this->em()->flush();
        $this->login($paul->getUser());
        $this->client->request('GET', '/p/sev-test/forum/nachrichten/'.$id);
        self::assertSelectorTextContains('[data-messages]', 'Hallo Paul!');
        self::assertSelectorTextContains('[data-messages]', 'Gelöschtes Profil');
        self::assertSelectorExists('[data-no-reply]');
        $this->em()->clear();
        $participant = $this->em()->getRepository(CommunityConversationMember::class)->findOneBy(['member' => $mia->getId()]);
        self::assertNotNull($participant);
        self::assertTrue($participant->hasLeft());
    }
}
