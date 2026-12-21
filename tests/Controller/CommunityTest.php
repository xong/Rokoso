<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Community\CommunityContext;
use App\Community\CommunityMailer;
use App\Community\CommunityPosting;
use App\Entity\CommunityCategory;
use App\Entity\CommunityMember;
use App\Entity\CommunityNotification;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\Organization;
use App\Entity\PublicSettings;
use App\Entity\User;
use App\Enum\CommunityAccess;
use App\Enum\CommunityNotificationType;
use App\Enum\NotificationEmail;
use App\Locale\Locales;
use App\Participation\PublicGuard;
use App\Repository\CommunityMemberRepository;
use App\Security\AccountDeleter;
use App\Tests\AppTestCase;
use App\Tests\Fake\FakeGravatarClient;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;

/**
 * Public forum: sign-up by mail link, review of first posts, visibility per category,
 * likes, mentions, solutions, bookmarks, leaving and account deletion.
 */
final class CommunityTest extends AppTestCase
{
    private User $admin;
    private Organization $org;
    private PublicSettings $settings;
    private CommunityCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        // the resend throttle of login links lives in the app cache
        self::getContainer()->get(CacheItemPoolInterface::class)->clear();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->org = $this->createOrganization($this->admin);
        $this->settings = (new PublicSettings($this->org))->setSlug('sev-test')->setForumEnabled(true);
        $this->category = (new CommunityCategory($this->org))->setName('Allgemein')->setSlug('allgemein')->setSolutions(true);
        $this->em()->persist($this->settings);
        $this->em()->persist($this->category);
        $this->em()->flush();
    }

    /**
     * @param array<string, mixed> $values
     */
    private function submitPublic(Crawler $crawler, string $button, array $values): Crawler
    {
        $form = $crawler->selectButton($button)->form();
        $data = array_replace_recursive($form->getPhpValues(), $values);
        $name = array_key_first($values);
        \assert(\is_string($name));
        $data[$name][PublicGuard::STAMP] = self::getContainer()->get(PublicGuard::class)->stamp(time() - 30);

        return $this->client->request('POST', $form->getUri(), $data);
    }

    private function member(User $user, string $username, bool $trusted = true): CommunityMember
    {
        $member = self::getContainer()->get(CommunityContext::class)->join($this->settings, $user, $username, null);
        $member->setTrustLevel($trusted ? 1 : 0);
        $this->em()->flush();

        return $member;
    }

    private function createTopic(string $title, string $body = 'Wer weiß, wann die Elternversammlung ist?'): CommunityTopic
    {
        $crawler = $this->client->request('GET', '/p/sev-test/forum/thema/neu');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Thema eröffnen')->form([
            'topic[title]' => $title,
            'topic[body]' => $body,
        ]));
        self::assertResponseRedirects();
        $topic = $this->em()->getRepository(CommunityTopic::class)->findOneBy(['title' => $title]);
        self::assertNotNull($topic);

        return $topic;
    }

    /** Sends the POST form of a post or topic action shown on the current page. */
    private function action(Crawler $crawler, string $suffix): void
    {
        $form = $crawler->filter('form[action$="'.$suffix.'"]');
        self::assertGreaterThan(0, $form->count(), 'No form for '.$suffix);
        $this->client->submit($form->first()->form());
    }

    public function testSignUpByMailLinkAndFirstPostIsReviewed(): void
    {
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Hier gibt es noch keine Themen.');

        $crawler = $this->client->request('GET', '/p/sev-test/forum/registrieren');
        self::assertResponseIsSuccessful();
        $this->submitPublic($crawler, 'Registrieren', ['signup' => [
            'email' => 'neu-forum@example.org', 'username' => 'neu.mama', 'name' => 'Nora Neu', 'notify' => '1', 'consent' => '1', 'adult' => '1',
        ]]);
        // Turbo only follows redirects after a form, so the answer is a page of its own
        self::assertResponseRedirects('/p/sev-test/forum/link-verschickt/registrieren');
        self::assertEmailCount(1);
        $link = $this->linkFromLastMail('/p/sev-test/forum/link/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Fast geschafft');
        self::assertNull($this->em()->getRepository(User::class)->findOneBy(['email' => 'neu-forum@example.org']));

        // mail scanners only see a button; the POST signs in and creates account and profile
        $crawler = $this->client->request('GET', $link);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Anmeldung abschließen')->form());
        self::assertResponseRedirects('/p/sev-test/forum');
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'neu-forum@example.org']);
        self::assertNotNull($user);
        self::assertTrue($user->isVerified());
        $member = self::getContainer()->get(CommunityMemberRepository::class)->findForUser($this->org, $user);
        self::assertNotNull($member);
        self::assertSame('neu.mama', $member->getUsername());
        self::assertSame(NotificationEmail::Daily, $member->getEmail());
        self::assertFalse($member->isTrusted());

        // the link works only once
        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(404);

        // the first topic waits for approval and is hidden from others
        $topic = $this->createTopic('Wann ist die Elternversammlung?');
        self::assertTrue($topic->isPending());
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertSelectorTextContains('main', 'nur du und die Moderation');

        $this->client->restart();
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertSelectorTextNotContains('main', 'Wann ist die Elternversammlung?');
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseStatusCodeSame(404);

        // the admin approves it in the review queue
        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/moderation');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Wann ist die Elternversammlung?');
        $this->action($crawler, '/approve');
        $this->em()->clear();
        $topic = $this->em()->getRepository(CommunityTopic::class)->find($topic->getId());
        self::assertNotNull($topic);
        self::assertFalse($topic->isPending());
        $approved = $this->em()->getRepository(CommunityNotification::class)->findOneBy(['type' => CommunityNotificationType::Approved]);
        self::assertNotNull($approved);

        $this->client->restart();
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertSelectorTextContains('main', 'Wann ist die Elternversammlung?');
    }

    public function testSignUpWithKnownAddressDoesNotRevealIt(): void
    {
        $this->createUser('bekannt@example.org', 'Bea Bekannt');
        $crawler = $this->client->request('GET', '/p/sev-test/forum/registrieren');
        $this->submitPublic($crawler, 'Registrieren', ['signup' => [
            'email' => 'bekannt@example.org', 'username' => 'bea', 'name' => '', 'consent' => '1', 'adult' => '1',
        ]]);
        self::assertResponseRedirects('/p/sev-test/forum/link-verschickt/registrieren');
        $link = $this->linkFromLastMail('/p/sev-test/forum/link/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Fast geschafft');

        $crawler = $this->client->request('GET', $link);
        $this->client->submit($crawler->selectButton('Anmeldung abschließen')->form());
        self::assertResponseRedirects('/p/sev-test/forum');
        self::assertCount(1, $this->em()->getRepository(User::class)->findBy(['email' => 'bekannt@example.org']));
        self::assertSame(1, $this->em()->getRepository(CommunityMember::class)->count(['username' => 'bea']));
    }

    public function testSignInByLinkAndSetAPassword(): void
    {
        $user = $this->createUser('link@example.org', 'Lena Link');
        $user->setPassword('');
        $this->member($user, 'lena');

        $crawler = $this->client->request('GET', '/p/sev-test/forum/anmelden');
        self::assertResponseIsSuccessful();
        $this->submitPublic($crawler, 'Link schicken', ['link_request' => ['email' => 'link@example.org']]);
        self::assertResponseRedirects('/p/sev-test/forum/link-verschickt/anmelden');
        self::assertEmailCount(1);
        $link = $this->linkFromLastMail('/p/sev-test/forum/link/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Anmeldelink');

        $crawler = $this->client->request('GET', $link);
        $this->client->submit($crawler->selectButton('Jetzt anmelden')->form());
        self::assertResponseRedirects('/p/sev-test/forum');

        // without a password so far: only a new one, no current one
        $crawler = $this->client->request('GET', '/p/sev-test/forum/einstellungen');
        self::assertSelectorTextContains('main', 'Passwort festlegen');
        self::assertSelectorTextContains('main', 'Angemeldet mit: link@example.org');
        $crawler = $this->client->request('GET', '/p/sev-test/forum/einstellungen/passwort');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('input[name="forum_password[currentPassword]"]');
        $this->client->submit($crawler->selectButton('Passwort festlegen')->form([
            'forum_password[plainPassword][first]' => 'lena-neues-passwort',
            'forum_password[plainPassword][second]' => 'lena-neues-passwort',
        ]));
        self::assertResponseRedirects('/p/sev-test/forum/einstellungen');
        $this->em()->clear();
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'link@example.org']);
        self::assertNotNull($user);
        self::assertTrue(self::getContainer()->get('security.user_password_hasher')->isPasswordValid($user, 'lena-neues-passwort'));

        // changing it later needs the current one
        $crawler = $this->client->request('GET', '/p/sev-test/forum/einstellungen/passwort');
        $this->client->submit($crawler->selectButton('Passwort ändern')->form([
            'forum_password[currentPassword]' => 'falsch-falsch',
            'forum_password[plainPassword][first]' => 'noch-ein-passwort',
            'forum_password[plainPassword][second]' => 'noch-ein-passwort',
        ]));
        self::assertResponseStatusCodeSame(422);
    }

    public function testStartPageAfterSignInIsChosenInTheProfile(): void
    {
        $this->member($this->admin, 'eva');
        $this->login($this->admin);

        // by default "Heute"; "/" stays "Heute" whatever is chosen, only /start (after signing in, app start) follows the choice
        $this->client->request('GET', '/start');
        self::assertResponseRedirects('/');
        $crawler = $this->client->request('GET', '/profile');
        self::assertSelectorTextContains('main', 'Startseite nach der Anmeldung');
        $this->client->submit($crawler->selectButton('Speichern')->form([
            'profile_form[startPage]' => 'forum:'.$this->org->getId(),
        ]));
        self::assertResponseRedirects('/profile');
        $this->client->request('GET', '/start');
        self::assertResponseRedirects('/p/sev-test/forum');
        // from the forum back into the app, on "Heute" of the organization
        $this->client->followRedirect();
        self::assertSelectorTextContains('a[href="/?org='.$this->org->getId().'"]', 'Zur App');
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $crawler = $this->client->request('GET', '/profile');
        $this->client->submit($crawler->selectButton('Speichern')->form(['profile_form[startPage]' => 'forums']));
        $this->client->request('GET', '/start');
        self::assertResponseRedirects('/foren');

        // a forum that is no longer the account's falls back to automatic
        $this->em()->getRepository(User::class)->createQueryBuilder('u')->update()
            ->set('u.startPage', ':page')->where('u.id = :id')
            ->setParameter('page', 'forum:999999')->setParameter('id', $this->admin->getId())
            ->getQuery()->execute();
        $this->client->request('GET', '/start');
        self::assertResponseRedirects('/');
    }

    public function testForumOnlyAccountsFindTheWayToAnOrganization(): void
    {
        $parent = $this->createUser('kita-mama@example.org', 'Kim Kita');
        $this->member($parent, 'kim');
        $this->login($parent);

        $this->client->request('GET', '/start');
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertResponseRedirects('/p/sev-test/forum');
        $this->client->followRedirect();
        self::assertSelectorExists('a[href="/organizations/new"]');
        self::assertSelectorNotExists('a[href^="/?org="]');
        $this->client->request('GET', '/foren');
        self::assertSelectorTextContains('main', 'Selbst in einer Elternvertretung aktiv?');

        // with an own organization the account is no longer forum-only
        $crawler = $this->client->request('GET', '/organizations/new');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('main form')->form(['organization_form[name]' => 'Kita-Elternrat Sonnenschein']));
        self::assertResponseRedirects();
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/foren');
        self::assertSelectorTextNotContains('main', 'Selbst in einer Elternvertretung aktiv?');
    }

    public function testProfilePictureUploadGravatarAndRemove(): void
    {
        $user = $this->createUser('bild@example.org', 'Bea Bild');
        $this->member($user, 'bea');
        $this->login($user);
        FakeGravatarClient::clear();
        $image = imagecreatetruecolor(4, 4);
        \assert(false !== $image);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $file = tempnam(sys_get_temp_dir(), 'avatar').'.png';
        file_put_contents($file, $png);
        $public = self::getContainer()->getParameter('kernel.project_dir').'/public/';
        $avatar = function (): ?string {
            $this->em()->clear();

            return $this->em()->getRepository(CommunityMember::class)->findOneBy(['username' => 'bea'])?->getAvatar();
        };

        // upload: the picture appears instead of the initials
        $crawler = $this->client->request('GET', '/p/sev-test/forum/einstellungen');
        $form = $crawler->selectButton('Hochladen')->form();
        $field = $form['forum_avatar[file]'];
        \assert($field instanceof FileFormField);
        $field->upload($file);
        $this->client->submit($form);
        self::assertResponseRedirects('/p/sev-test/forum/einstellungen');
        $uploaded = $avatar();
        self::assertNotNull($uploaded);
        self::assertFileExists($public.$uploaded);
        $this->client->request('GET', '/p/sev-test/forum/u/bea');
        self::assertSelectorExists('main img[src*="/'.$uploaded.'"]');

        // Gravatar only on request, with the hash of the address; nothing there = nothing changes
        $crawler = $this->client->request('GET', '/p/sev-test/forum/einstellungen');
        self::assertNull(FakeGravatarClient::lastUrl());
        $this->client->submit($crawler->selectButton('Bild von Gravatar übernehmen')->form());
        self::assertResponseRedirects('/p/sev-test/forum/einstellungen');
        $url = FakeGravatarClient::lastUrl();
        self::assertNotNull($url);
        self::assertStringContainsString(hash('sha256', 'bild@example.org'), $url);
        self::assertStringNotContainsString('bild@example.org', $url);
        self::assertSame($uploaded, $avatar());

        FakeGravatarClient::$picture = $png;
        $crawler = $this->client->request('GET', '/p/sev-test/forum/einstellungen');
        $this->client->submit($crawler->selectButton('Bild von Gravatar übernehmen')->form());
        $imported = $avatar();
        self::assertNotNull($imported);
        self::assertNotSame($uploaded, $imported);
        self::assertFileDoesNotExist($public.$uploaded);
        self::assertFileExists($public.$imported);

        $crawler = $this->client->request('GET', '/p/sev-test/forum/einstellungen');
        $this->client->submit($crawler->selectButton('Bild entfernen')->form());
        self::assertNull($avatar());
        self::assertFileDoesNotExist($public.$imported);
        unlink($file);
        FakeGravatarClient::clear();
    }

    public function testForumIsOnlyVisibleWhenEnabled(): void
    {
        $this->settings->setForumEnabled(false);
        $this->em()->flush();

        $this->client->request('GET', '/p/sev-test/forum');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/p/sev-test');
        self::assertSelectorNotExists('#forum-heading');

        // admins of the organization see a preview
        $this->login($this->admin);
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Vorschau');
    }

    public function testMembersOnlyCategoryIsHiddenFromGuests(): void
    {
        $intern = (new CommunityCategory($this->org))->setName('Intern')->setSlug('intern')->setAccess(CommunityAccess::Members);
        $this->em()->persist($intern);
        $this->em()->flush();
        $this->login($this->createUser('mia@example.org', 'Mia Mitglied'));
        $this->member($this->em()->getRepository(User::class)->findOneBy(['email' => 'mia@example.org']) ?? throw new \LogicException(), 'mia');

        $crawler = $this->client->request('GET', '/p/sev-test/forum/thema/neu');
        $this->client->submit($crawler->selectButton('Thema eröffnen')->form([
            'topic[category]' => (string) $intern->getId(),
            'topic[title]' => 'Nur für Angemeldete',
            'topic[body]' => 'Hier geht es um Interna.',
        ]));
        $topic = $this->em()->getRepository(CommunityTopic::class)->findOneBy(['title' => 'Nur für Angemeldete']);
        self::assertNotNull($topic);
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseIsSuccessful();
        $crawler = $this->client->request('GET', '/p/sev-test/forum/thema/neu');
        $this->client->submit($crawler->selectButton('Thema eröffnen')->form([
            'topic[category]' => (string) $this->category->getId(),
            'topic[title]' => 'Für alle sichtbar',
            'topic[body]' => 'Das dürfen alle lesen.',
        ]));
        self::assertResponseRedirects();

        $this->client->restart();
        // the start page of the public page shows the latest public topics
        $this->client->request('GET', '/p/sev-test');
        self::assertSelectorTextContains('#forum', 'Für alle sichtbar');
        self::assertSelectorTextNotContains('#forum', 'Nur für Angemeldete');
        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertSelectorTextNotContains('main', 'Nur für Angemeldete');
        $this->client->request('GET', '/p/sev-test/forum/suche?q=Interna');
        self::assertSelectorTextNotContains('main', 'Nur für Angemeldete');
    }

    public function testLikesMentionsSolutionsAndBookmarks(): void
    {
        $anna = $this->createUser('anna-forum@example.org', 'Anna');
        $ben = $this->createUser('ben-forum@example.org', 'Ben');
        $annaMember = $this->member($anna, 'anna');
        $benMember = $this->member($ben, 'ben');

        $this->login($anna);
        $topic = $this->createTopic('Frage zum Schulweg');
        self::assertFalse($topic->isPending());

        $this->login($ben);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $this->client->submit($crawler->filter('form[action$="/antworten"]')->form(['reply[body]' => 'Hallo @anna, der Schulweg ist ausgeschildert.']));
        self::assertResponseRedirects();
        $answer = $this->em()->getRepository(CommunityPost::class)->findOneBy(['topic' => $topic, 'number' => 2]);
        self::assertNotNull($answer);
        $mention = $this->em()->getRepository(CommunityNotification::class)->findOneBy(['member' => $annaMember, 'type' => CommunityNotificationType::Mention]);
        self::assertNotNull($mention);

        // Anna likes the answer, marks it as the solution and bookmarks it
        $this->login($anna);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/benachrichtigungen');
        self::assertSelectorTextContains('main', 'ben hat dich in „Frage zum Schulweg“ erwähnt');
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $this->action($crawler, '/beitrag/'.$answer->getId().'/like');
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $this->action($crawler, '/beitrag/'.$answer->getId().'/solution');
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $this->action($crawler, '/beitrag/'.$answer->getId().'/bookmark');

        $this->em()->clear();
        $topic = $this->em()->getRepository(CommunityTopic::class)->find($topic->getId());
        $benMember = $this->em()->getRepository(CommunityMember::class)->find($benMember->getId());
        self::assertNotNull($topic);
        self::assertNotNull($benMember);
        self::assertSame($answer->getId(), $topic->getSolution()?->getId());
        self::assertSame(1, $benMember->getLikesReceived());
        $types = array_map(static fn (CommunityNotification $n): CommunityNotificationType => $n->getType(), $this->em()->getRepository(CommunityNotification::class)->findBy(['member' => $benMember]));
        self::assertContains(CommunityNotificationType::Like, $types);
        self::assertContains(CommunityNotificationType::Solution, $types);

        $this->client->request('GET', '/p/sev-test/forum/lesezeichen');
        self::assertSelectorTextContains('main', 'Frage zum Schulweg');
        $this->client->request('GET', '/p/sev-test/forum/suche?q=ausgeschildert');
        self::assertSelectorTextContains('main', 'Frage zum Schulweg');
        $this->client->request('GET', '/p/sev-test/forum/u/ben');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'ausgeschildert');
    }

    public function testNotificationMailsOnlyWithConsent(): void
    {
        $anna = $this->createUser('anna-mail@example.org', 'Anna');
        $ben = $this->createUser('ben-mail@example.org', 'Ben');
        $this->member($anna, 'anna')->setEmail(NotificationEmail::Instant);
        $this->member($ben, 'ben');
        $this->em()->flush();

        $this->login($anna);
        $topic = $this->createTopic('Mails im Forum');
        $this->login($ben);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $this->client->submit($crawler->filter('form[action$="/antworten"]')->form(['reply[body]' => 'Eine Antwort für @anna und dich.']));
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $this->client->submit($crawler->filter('form[action$="/antworten"]')->form(['reply[body]' => 'Und noch eine für @ben selbst.']));

        // Anna reads the forum in Ukrainian: her notifications follow
        $this->login($anna);
        $this->client->getCookieJar()->set(new Cookie(Locales::COOKIE, 'uk'));
        $this->client->request('GET', '/p/sev-test/forum');
        self::assertSame('uk', $this->em()->getRepository(CommunityMember::class)->findOneBy(['username' => 'anna'])?->getLocale());

        $sent = self::getContainer()->get(CommunityMailer::class)->sendDue(new \DateTimeImmutable('+10 minutes'));
        self::assertSame(1, $sent);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'To', 'anna-mail@example.org');
        self::assertEmailHeaderSame($email, 'List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        self::assertEmailHeaderSame($email, 'Subject', 'SEV Musterstadt: 2 новини на форумі');
        self::assertSame(0, self::getContainer()->get(CommunityMailer::class)->sendDue(new \DateTimeImmutable('+20 minutes')));
    }

    public function testLeavingAnonymisesPostsAndKeepsSuspension(): void
    {
        $anna = $this->createUser('anna-leave@example.org', 'Anna');
        $member = $this->member($anna, 'anna');

        $this->login($anna);
        $topic = $this->createTopic('Ein Thema, das bleibt');
        $member = $this->em()->getRepository(CommunityMember::class)->find($member->getId()) ?? throw new \LogicException();
        $member->suspend(new \DateTimeImmutable('+7 days'), 'Bitte freundlich bleiben');
        $this->em()->flush();

        $crawler = $this->client->request('GET', '/p/sev-test/forum/einstellungen');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Forum verlassen')->form());
        self::assertResponseRedirects('/p/sev-test/forum');

        $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertSelectorTextContains('main', 'Gelöschtes Profil');
        self::assertSelectorTextNotContains('main', 'anna');

        // joining again creates a fresh profile, the suspension stays
        $crawler = $this->client->request('GET', '/p/sev-test/forum/beitreten');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Profil anlegen')->form(['join[username]' => 'anna2', 'join[adult]' => '1']));
        self::assertResponseRedirects();
        $new = self::getContainer()->get(CommunityMemberRepository::class)->findForUser($this->org, $anna);
        self::assertNotNull($new);
        self::assertSame('anna2', $new->getUsername());
        self::assertTrue($new->isSuspended());
    }

    public function testDeletingTheAccountAnonymisesForumProfiles(): void
    {
        $anna = $this->createUser('anna-delete@example.org', 'Anna');
        $member = $this->member($anna, 'anna');
        $this->login($anna);
        $topic = $this->createTopic('Bleibt nach dem Löschen');

        $repository = $this->em()->getRepository(User::class);
        self::getContainer()->get(AccountDeleter::class)->delete($repository->find($anna->getId()) ?? throw new \LogicException(), $repository->find($this->admin->getId()) ?? throw new \LogicException());
        $this->em()->clear();
        $member = $this->em()->getRepository(CommunityMember::class)->find($member->getId());
        $post = $this->em()->getRepository(CommunityPost::class)->findOneBy(['topic' => $topic->getId()]);
        self::assertNotNull($post);
        self::assertTrue(null === $member || $member->isDeleted());
        self::assertSame('Wer weiß, wann die Elternversammlung ist?', $post->getBody());
    }

    public function testUnsubscribeLinkTurnsMailsOff(): void
    {
        $anna = $this->createUser('anna-unsub@example.org', 'Anna');
        $member = $this->member($anna, 'anna')->setEmail(NotificationEmail::Daily);
        $this->em()->flush();

        $url = self::getContainer()->get(CommunityMailer::class)->unsubscribeUrl($member);
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('E-Mails abbestellen')->form());
        self::assertResponseIsSuccessful();
        $this->em()->clear();
        self::assertSame(NotificationEmail::Off, $this->em()->getRepository(CommunityMember::class)->find($member->getId())?->getEmail());

        $this->client->request('GET', $url.'x');
        self::assertResponseStatusCodeSame(404);
    }

    /** Adds numbered replies directly, without notifications. */
    private function addReplies(CommunityTopic $topic, CommunityMember $author, int $count): void
    {
        $topic = $this->em()->getRepository(CommunityTopic::class)->find($topic->getId()) ?? throw new \LogicException();
        $author = $this->em()->getRepository(CommunityMember::class)->find($author->getId()) ?? throw new \LogicException();
        for ($i = 0; $i < $count; ++$i) {
            $number = $topic->nextNumber();
            $this->em()->persist((new CommunityPost($topic, $author))->setBody('Antwort Nummer '.$number)->setNumber($number));
        }
        $topic->setHighestNumber($number ?? $topic->getHighestNumber())->setPostCount($topic->getPostCount() + $count);
        $this->em()->flush();
    }

    /** @return list<int> */
    private function numbers(Crawler $crawler): array
    {
        return array_map(intval(...), $crawler->filter('li[data-number]')->each(static fn (Crawler $li): string => (string) $li->attr('data-number')));
    }

    private function token(Crawler $crawler): string
    {
        return (string) $crawler->filter('[data-community-topic-token-value]')->attr('data-community-topic-token-value');
    }

    /**
     * Sends JSON like the docked editor and returns the decoded answer.
     *
     * @param array<string, string> $data
     *
     * @return array<mixed>
     */
    private function postJson(string $url, array $data): array
    {
        $this->client->request('POST', $url, [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], (string) json_encode($data));
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($answer) ? $answer : [];
    }

    public function testEndlessTopicViewLoadsPostsAndTracksReading(): void
    {
        $anna = $this->createUser('anna-stream@example.org', 'Anna');
        $ben = $this->createUser('ben-stream@example.org', 'Ben');
        $this->member($anna, 'anna');
        $benMember = $this->member($ben, 'ben');
        $this->login($anna);
        $topic = $this->createTopic('Langes Thema');
        $this->addReplies($topic, $benMember, 44);
        $id = $topic->getId();

        // a number in the URL shows the page of that post and marks it as the target
        $this->login($ben);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$id.'/30');
        self::assertResponseIsSuccessful();
        self::assertSame(range(21, 40), $this->numbers($crawler));
        self::assertSelectorExists('[data-community-topic-target-value="30"]');
        $token = $this->token($crawler);

        // the stream loads the next and earlier posts as fragments
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$id.'/beitraege?after=40');
        self::assertSame(range(41, 45), $this->numbers($crawler));
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$id.'/beitraege?before=21');
        self::assertSame(range(1, 20), $this->numbers($crawler));
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$id.'/beitraege?near=10');
        self::assertContains(10, $this->numbers($crawler));
        self::assertSame(5, $this->numbers($crawler)[0]);

        // the reading position only moves forward and needs the token
        $state = static fn (): int => self::getContainer()->get(CommunityPosting::class)->state(
            self::getContainer()->get('doctrine')->getManager()->find(CommunityTopic::class, $id) ?? throw new \LogicException(),
            self::getContainer()->get('doctrine')->getManager()->find(CommunityMember::class, $benMember->getId()) ?? throw new \LogicException(),
        )->getLastRead();
        $this->client->request('POST', '/p/sev-test/forum/t/'.$id.'/gelesen', ['_token' => 'falsch', 'number' => 40]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/p/sev-test/forum/t/'.$id.'/gelesen', ['_token' => $token, 'number' => 40]);
        self::assertResponseStatusCodeSame(204);
        $this->client->request('POST', '/p/sev-test/forum/t/'.$id.'/gelesen', ['_token' => $token, 'number' => 12]);
        $this->client->request('POST', '/p/sev-test/forum/t/'.$id.'/gelesen', ['_token' => $token, 'number' => 999]);
        $this->em()->clear();
        self::assertSame(45, $state());
    }

    public function testDockedEditorRepliesByJsonAndPreviews(): void
    {
        $anna = $this->createUser('anna-dock@example.org', 'Anna');
        $ben = $this->createUser('ben-dock@example.org', 'Ben');
        $this->member($anna, 'anna');
        $this->member($ben, 'ben');
        $this->login($anna);
        $topic = $this->createTopic('Antworten im Editor');
        $id = $topic->getId();

        $this->login($ben);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$id);
        $token = $this->token($crawler);
        $this->client->request('POST', '/p/sev-test/forum/vorschau', ['_token' => $token, 'body' => 'Hallo **@anna**']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<strong>', (string) $this->client->getResponse()->getContent());

        $form = $crawler->filter('form[action$="/antworten"]')->form();
        $values = $form->getPhpValues();
        $values['reply']['body'] = '';
        $this->client->request('POST', $form->getUri(), $values, [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(422);
        self::assertNotEmpty(json_decode((string) $this->client->getResponse()->getContent(), true)['errors']);

        $values['reply']['body'] = 'Eine Antwort aus dem angedockten Editor.';
        $values['reply']['replyTo'] = '1';
        $this->client->request('POST', $form->getUri(), $values, [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(2, $data['number']);
        self::assertStringEndsWith('/t/'.$id.'/2#post-2', $data['url']);
        $post = $this->em()->getRepository(CommunityPost::class)->findOneBy(['topic' => $id, 'number' => 2]);
        self::assertNotNull($post);
        self::assertSame(1, $post->getReplyTo());
    }

    public function testPostActionsReturnTheChangedPostAsFragment(): void
    {
        $anna = $this->createUser('anna-fragment@example.org', 'Anna');
        $ben = $this->createUser('ben-fragment@example.org', 'Ben');
        $this->member($anna, 'anna');
        $this->member($ben, 'ben');
        $this->login($anna);
        $topic = $this->createTopic('Gefällt mir ohne Neuladen');
        $first = $this->em()->getRepository(CommunityPost::class)->findOneBy(['topic' => $topic->getId(), 'number' => 1]);
        self::assertNotNull($first);

        $this->login($ben);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $token = $this->token($crawler);
        $crawler = $this->client->request('POST', '/p/sev-test/forum/beitrag/'.$first->getId().'/like', ['_token' => $token], [], ['HTTP_X_COMMUNITY_FRAGMENT' => '1']);
        self::assertResponseIsSuccessful();
        self::assertSame([1], $this->numbers($crawler));
        self::assertSame('true', $crawler->filter('[data-shortcut="like"]')->attr('aria-pressed'));
        self::assertSame(1, $this->em()->getRepository(CommunityPost::class)->find($first->getId())?->getLikeCount());
    }

    public function testModeratorsHidePostsFromTheMoreMenu(): void
    {
        $anna = $this->createUser('anna-hide@example.org', 'Anna');
        $member = $this->member($anna, 'anna');
        $this->login($anna);
        $topic = $this->createTopic('Ruhige Ansicht');
        $this->addReplies($topic, $member, 1);

        // the admin moderates: hiding sits in the "…" menu of the post, no extra row under every post
        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $reply = $crawler->filter('li[data-number="2"]');
        self::assertCount(1, $reply->filter('details form[action$="/hide"]'));
        self::assertStringNotContainsString('Moderation:', $reply->text());
        $this->client->submit($reply->filter('details form[action$="/hide"]')->form());
        $post = $this->em()->getRepository(CommunityPost::class)->findOneBy(['topic' => $topic->getId(), 'number' => 2]);
        self::assertTrue($post?->isHidden());
    }

    public function testRepliesLikersAndLiveStateOfATopic(): void
    {
        $anna = $this->createUser('anna-live@example.org', 'Anna');
        $ben = $this->createUser('ben-live@example.org', 'Ben');
        $this->member($anna, 'anna');
        $benMember = $this->member($ben, 'ben');
        $this->login($anna);
        $topic = $this->createTopic('Antworten aufklappen');
        $id = $topic->getId();
        $this->addReplies($topic, $benMember, 2);
        // #3 answers #1 – not the very next post, so #1 shows "1 Antwort"
        $third = $this->em()->getRepository(CommunityPost::class)->findOneBy(['topic' => $id, 'number' => 3]);
        $first = $this->em()->getRepository(CommunityPost::class)->findOneBy(['topic' => $id, 'number' => 1]);
        self::assertNotNull($third);
        self::assertNotNull($first);
        $third->setReplyTo(1);
        $this->em()->flush();

        $this->login($ben);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$id);
        $token = $this->token($crawler);
        $toggle = $crawler->filter('#post-1 [aria-controls="post-1-replies"]');
        self::assertCount(1, $toggle);
        self::assertStringContainsString('1 Antwort', $toggle->text());
        self::assertCount(0, $crawler->filter('[aria-controls="post-2-replies"]'));

        $crawler = $this->client->request('GET', (string) $toggle->attr('data-url'));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Antwort Nummer 3', $crawler->text());
        self::assertSelectorExists('[data-community-topic-number-param="3"]');

        // who liked it, opened below the post
        $this->client->request('POST', '/p/sev-test/forum/beitrag/'.$first->getId().'/like', ['_token' => $token]);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/beitrag/'.$first->getId().'/likes');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('a[href="/p/sev-test/forum/u/ben"]'));

        // the live state lists numbers and dates for "n neue Antworten"
        $this->client->request('GET', '/p/sev-test/forum/t/'.$id.'/stand');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $state = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame([1, 2, 3], array_column($state['stream'], 0));
        self::assertSame('Antworten aufklappen', $state['title']);
    }

    public function testEditingInTheDockedEditorByJson(): void
    {
        $anna = $this->createUser('anna-edit@example.org', 'Anna');
        $ben = $this->createUser('ben-edit@example.org', 'Ben');
        $this->member($anna, 'anna');
        $this->member($ben, 'ben');
        $this->login($anna);
        $topic = $this->createTopic('Bearbeiten im Editor', 'Der erste Text des Themas.');
        $first = $this->em()->getRepository(CommunityPost::class)->findOneBy(['topic' => $topic->getId(), 'number' => 1]);
        self::assertNotNull($first);
        $url = '/p/sev-test/forum/beitrag/'.$first->getId().'/bearbeiten';
        $json = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];

        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $token = $this->token($crawler);
        self::assertSelectorExists('[data-action~="community-composer#edit"][data-community-composer-url-param="'.$url.'"]');

        $this->client->request('GET', $url, [], [], $json);
        self::assertResponseIsSuccessful();
        self::assertSame(
            ['body' => 'Der erste Text des Themas.', 'title' => 'Bearbeiten im Editor', 'number' => 1],
            json_decode((string) $this->client->getResponse()->getContent(), true),
        );

        $this->postJson($url, ['_token' => 'falsch', 'body' => 'Neu', 'title' => 'Neuer Titel']);
        self::assertResponseStatusCodeSame(403);
        $errors = $this->postJson($url, ['_token' => $token, 'body' => 'Ein neuer Text.', 'title' => 'Kurz']);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('errors', $errors);
        self::assertNotEmpty($errors['errors']);

        $data = $this->postJson($url, ['_token' => $token, 'body' => 'Ein **neuer** Text.', 'title' => 'Bearbeitet im Editor']);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $data['number']);
        self::assertSame('Bearbeitet im Editor', $data['title']);
        self::assertStringContainsString('<strong>neuer</strong>', $data['html']);
        self::assertStringContainsString('id="post-1"', $data['html']);
        $this->em()->clear();
        self::assertSame('Bearbeitet im Editor', $this->em()->getRepository(CommunityTopic::class)->find($topic->getId())?->getTitle());

        // others may not edit
        $this->login($ben);
        $this->client->request('GET', $url, [], [], $json);
        self::assertResponseStatusCodeSame(403);
    }

    public function testSearchHighlightsAndFiltersTheHits(): void
    {
        $anna = $this->createUser('anna-search@example.org', 'Anna');
        $this->member($anna, 'anna');
        $this->login($anna);
        $topic = $this->createTopic('Ferienbetreuung im Sommer', 'Gibt es eine Ferienbetreuung an der Grundschule?');
        $org = $this->em()->find(Organization::class, $this->org->getId()) ?? throw new \LogicException();
        $this->em()->persist((new CommunityCategory($org))->setName('Schule')->setSlug('schule'));
        $this->em()->flush();
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $this->client->submit($crawler->filter('form[action$="/antworten"]')->form(['reply[body]' => str_repeat('Lange Einleitung ohne das Wort. ', 5).'Die Ferienbetreuung <b>beginnt</b> im Juli.']));
        self::assertResponseRedirects();

        $crawler = $this->client->request('GET', '/p/sev-test/forum/suche?q=ferienbetreuung');
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('main a.font-medium[href*="#post-"]'));
        self::assertSame('Ferienbetreuung', $crawler->filter('mark.community-mark')->first()->text());
        // the reply starts the snippet just before the hit and keeps its HTML escaped
        $snippet = $crawler->filter('main li')->reduce(static fn (Crawler $li): bool => str_contains($li->text(), 'Juli'));
        self::assertStringStartsWith('…', $snippet->filter('p.text-sm')->text());
        self::assertCount(0, $snippet->filter('b'));
        // the header search gives way to the search field with filters
        self::assertCount(0, $crawler->filter('#community-search'));
        self::assertCount(1, $crawler->filter('#community-search-q[value="ferienbetreuung"]'));

        $crawler = $this->client->request('GET', '/p/sev-test/forum/suche?q=ferienbetreuung&in=themen');
        self::assertCount(1, $crawler->filter('main a.font-medium[href*="#post-"]'));
        $crawler = $this->client->request('GET', '/p/sev-test/forum/suche?q=ferienbetreuung&kategorie=schule');
        self::assertCount(0, $crawler->filter('main a.font-medium[href*="#post-"]'));
        $crawler = $this->client->request('GET', '/p/sev-test/forum/suche?q=ferienbetreuung&kategorie=allgemein&zeitraum=woche');
        self::assertCount(2, $crawler->filter('main a.font-medium[href*="#post-"]'));
        self::assertCount(1, $crawler->filter('#community-search-category option[value="allgemein"][selected]'));
        // unknown filter values are ignored, empty ones dropped by the EmptyQueryListener
        $this->client->request('GET', '/p/sev-test/forum/suche?q=ferienbetreuung&kategorie=gibtsnicht&zeitraum=morgen');
        self::assertResponseIsSuccessful();
    }

    public function testBellMenuAndPostersOfTheTopicList(): void
    {
        $anna = $this->createUser('anna-bell@example.org', 'Anna');
        $ben = $this->createUser('ben-bell@example.org', 'Ben');
        $this->member($anna, 'anna');
        $this->member($ben, 'ben');
        $this->login($anna);
        $topic = $this->createTopic('Glocke und Beteiligte');

        $this->login($ben);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $this->client->submit($crawler->filter('form[action$="/antworten"]')->form(['reply[body]' => 'Hallo @anna, ich bin dabei.']));
        $crawler = $this->client->request('GET', '/p/sev-test/forum');
        $row = $crawler->filter('main li')->reduce(static fn (Crawler $li): bool => str_contains($li->text(), 'Glocke und Beteiligte'));
        // the author of the topic first, then the others by their last post
        self::assertSame(['anna', 'ben'], $row->filter('span.ring-surface[title]')->each(static fn (Crawler $c): string => (string) $c->attr('title')));

        $this->login($anna);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertCount(1, $crawler->filter('turbo-frame#community-bell[loading="lazy"]'));
        $crawler = $this->client->request('GET', '/p/sev-test/forum/benachrichtigungen/neueste?back=/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('ben hat dich in „Glocke und Beteiligte“ erwähnt', $crawler->filter('turbo-frame#community-bell')->text());

        // "Alle gelesen" returns to the page the menu was opened on – but only to a local path
        $form = $crawler->filter('form[action$="/benachrichtigungen/gelesen"]')->form();
        self::assertSame('/p/sev-test/forum/t/'.$topic->getId(), $form->getValues()['back']);
        $this->client->submit($form);
        self::assertResponseRedirects('/p/sev-test/forum/t/'.$topic->getId());
        $this->client->submit($form, ['back' => '//evil.example/']);
        self::assertResponseRedirects('/p/sev-test/forum/benachrichtigungen');
        $crawler = $this->client->request('GET', '/p/sev-test/forum/benachrichtigungen/neueste');
        self::assertCount(0, $crawler->filter('form[action$="/benachrichtigungen/gelesen"]'));

        $this->client->request('GET', '/logout');
        $this->client->request('GET', '/p/sev-test/forum/benachrichtigungen/neueste');
        self::assertResponseRedirects();
    }

    public function testModeratorsManageCategoriesAndSuspend(): void
    {
        $ben = $this->createUser('ben-mod@example.org', 'Ben');
        $benMember = $this->member($ben, 'ben');

        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/moderation/kategorien/neu');
        self::assertResponseIsSuccessful();
        // colours by name, not as translation keys
        self::assertSelectorTextContains('#category_color', 'Moosgrün');
        self::assertSelectorTextNotContains('#category_color', 'community.category');
        $this->client->submit($crawler->selectButton('Speichern')->form([
            'category[name]' => 'Ankündigungen',
            'category[slug]' => 'ankuendigungen',
        ]));
        self::assertResponseRedirects('/p/sev-test/forum/moderation/kategorien');
        $this->client->request('GET', '/p/sev-test/forum/c/ankuendigungen');
        self::assertResponseIsSuccessful();

        $crawler = $this->client->request('GET', '/p/sev-test/forum/moderation/mitglieder/'.$benMember->getId().'/sperren');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Sperren')->form(['suspend[days]' => '7', 'suspend[reason]' => 'Zu viel Werbung']));
        self::assertResponseRedirects('/p/sev-test/forum/u/ben');

        $this->login($ben);
        $this->client->request('GET', '/p/sev-test/forum/thema/neu');
        self::assertResponseStatusCodeSame(403);
    }
}
