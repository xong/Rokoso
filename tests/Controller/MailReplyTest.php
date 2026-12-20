<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Community\CommunityContext;
use App\Community\CommunityMailer;
use App\Entity\Comment;
use App\Entity\CommunityCategory;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\MailAccount;
use App\Entity\Message;
use App\Entity\Organization;
use App\Entity\Project;
use App\Entity\PublicSettings;
use App\Entity\User;
use App\Enum\MailReplyKind;
use App\Enum\MessageType;
use App\Enum\NotificationEmail;
use App\Enum\OrganizationRole;
use App\Mail\MailboxReader;
use App\Mail\MailReplyAddresses;
use App\Mail\MailSynchronizer;
use App\Tests\AppTestCase;
use App\Tests\Fake\FakeMailboxReader;
use Symfony\Component\Mime\Email;

/**
 * Plus-address test of a mailbox and answering notifications by email (Entscheidung 115).
 */
final class MailReplyTest extends AppTestCase
{
    private User $admin;
    private User $member;
    private Organization $org;
    private MailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->member = $this->createUser();
        $this->org = $this->createOrganization($this->admin);
        $this->org->addMember($this->member, OrganizationRole::Member);
        $this->account = $this->createMailAccount($this->org, 'sev@example.org');
        // the first fetch of an account brings old mail: start with a fetched mailbox
        $this->account->setSyncPosition(1, 0);
        $this->em()->flush();
    }

    private function sync(string ...$raws): void
    {
        $reader = static::getContainer()->get(MailboxReader::class);
        self::assertInstanceOf(FakeMailboxReader::class, $reader);
        foreach ($raws as $raw) {
            $reader->add($raw);
        }
        $account = $this->em()->find(MailAccount::class, $this->account->getId());
        self::assertNotNull($account);
        $reader->uidValidity = $account->getUidValidity() ?? 1;
        static::getContainer()->get(MailSynchronizer::class)->sync($account);
    }

    private function raw(string $to, string $body, string $from = 'owner@example.org', string $extraHeaders = ''): string
    {
        static $n = 0;
        ++$n;

        return "From: Eva Owner <$from>\r\nTo: <$to>\r\nSubject: Re: Benachrichtigung\r\nDate: Mon, 21 Dec 2026 10:00:00 +0100\r\n"
            ."Message-ID: <reply$n@example.org>\r\n{$extraHeaders}Content-Type: text/plain; charset=utf-8\r\n\r\n$body\r\n";
    }

    private function account(): MailAccount
    {
        $this->em()->clear();
        $account = $this->em()->find(MailAccount::class, $this->account->getId());
        self::assertNotNull($account);

        return $account;
    }

    private function enable(): void
    {
        $account = $this->account();
        $account->verifyPlus($account->getPlusTestCode() ?? $account->startPlusTest());
        $account->setReplyByMail(true);
        $this->em()->flush();
    }

    public function testPlusTestIsFoundWhenFetchingAndAnsweringCanBeSwitchedOn(): void
    {
        $this->login($this->admin);
        $this->client->request('GET', '/mail-accounts/'.$this->account->getId().'/edit');
        self::assertSelectorTextContains('#plus', 'Noch nicht geprüft');
        $this->client->submitForm('Plus-Adressen prüfen');
        self::assertResponseRedirects();
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        $code = $this->account()->getPlusTestCode();
        self::assertNotNull($code);
        self::assertSame('sev+t'.$code.'@example.org', $email->getTo()[0]->getAddress());
        self::assertSame('sev@example.org', $email->getFrom()[0]->getAddress());
        self::assertStringContainsString('/mail-accounts/'.$this->account->getId().'/plus/'.$code, (string) $email->getTextBody());

        $this->client->followRedirect();
        self::assertSelectorTextContains('#plus', 'Testmail an sev+t'.$code.'@example.org verschickt');

        // the provider delivered it: found when fetching, not imported
        $this->sync($this->raw('sev+t'.$code.'@example.org', 'Test', 'sev@example.org'));
        self::assertTrue($this->account()->isPlusVerified());
        self::assertSame(0, $this->em()->getRepository(Message::class)->count([]));

        $this->client->request('GET', '/mail-accounts/'.$this->account->getId().'/edit');
        self::assertSelectorTextContains('#plus', 'Plus-Adressen funktionieren');
        $this->client->submitForm('Antworten per E-Mail einschalten');
        self::assertTrue($this->account()->isReplyByMail());

        // another address: test again
        $account = $this->account()->setEmailAddress('info@example.org');
        self::assertFalse($account->isPlusVerified());
        self::assertFalse($account->isReplyByMail());
    }

    public function testLinkInTheTestMailConfirms(): void
    {
        $code = $this->account()->startPlusTest();
        $this->em()->flush();
        $this->login($this->admin);
        $this->client->request('GET', '/mail-accounts/'.$this->account->getId().'/plus/0000000000000000');
        self::assertFalse($this->account()->isPlusVerified());
        $this->client->request('GET', '/mail-accounts/'.$this->account->getId().'/plus/'.$code);
        self::assertResponseRedirects();
        self::assertTrue($this->account()->isPlusVerified());

        // members who do not manage the mailbox cannot
        $this->login($this->member);
        $this->client->request('GET', '/mail-accounts/'.$this->account->getId().'/plus/'.$code);
        self::assertResponseStatusCodeSame(403);
    }

    public function testNotificationAnsweredByEmailBecomesAComment(): void
    {
        $project = (new Project($this->admin))->setName('Elternabend')->setOrganization($this->org);
        $this->em()->persist($project);
        $this->em()->flush();

        // without answering by email: no reply address
        $this->login($this->member);
        $this->client->request('GET', '/projects/'.$project->getId());
        $this->client->submitForm('Kommentieren', ['body' => '@Eva Owner, der Raum ist gebucht.']);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame([], $email->getReplyTo());

        $this->enable();
        $this->client->request('GET', '/projects/'.$project->getId());
        $this->client->submitForm('Kommentieren', ['body' => '@Eva Owner, Beamer ist auch da.']);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        $replyTo = $email->getReplyTo()[0]->getAddress();
        self::assertMatchesRegularExpression('/^sev\+r[0-9a-f]{16}@example\.org$/', $replyTo);
        self::assertStringContainsString('##-', (string) $email->getTextBody());

        // the answer: only the new text, as Eva, notifies the member; not imported into the mailbox
        $this->sync($this->raw($replyTo, "Super, danke!\n\nAm 21.12.2026 um 09:00 schrieb Rokoso <system@rokoso.de>:\n> ##- Antworte oberhalb dieser Zeile -##\n> Anna hat dich erwähnt"));
        $this->em()->clear();
        $comments = $this->em()->getRepository(Comment::class)->findBy(['project' => $project->getId()], ['id' => 'ASC']);
        self::assertCount(3, $comments);
        self::assertSame('Super, danke!', $comments[2]->getBody());
        self::assertSame('owner@example.org', $comments[2]->getAuthor()?->getEmail());
        self::assertSame(0, $this->em()->getRepository(Message::class)->count([]));

        // someone else sending to the address: an ordinary mail of the mailbox; out of office notes vanish
        $this->sync(
            $this->raw($replyTo, 'Ich auch!', 'fremd@example.net'),
            $this->raw($replyTo, 'Bin im Urlaub.', 'owner@example.org', "Auto-Submitted: auto-replied\r\n"),
        );
        self::assertSame(3, $this->em()->getRepository(Comment::class)->count(['project' => $project->getId()]));
        self::assertSame(1, $this->em()->getRepository(Message::class)->count([]));

        // nothing left above the quote: the person learns it, nothing is posted
        $this->sync($this->raw($replyTo, "> Anna hat dich erwähnt\n"));
        self::assertSame(3, $this->em()->getRepository(Comment::class)->count(['project' => $project->getId()]));
        $messages = self::getMailerMessages();
        $last = end($messages);
        self::assertInstanceOf(Email::class, $last);
        self::assertSame('Antwort nicht übernommen: Re: Benachrichtigung', $last->getSubject());
        self::assertSame('owner@example.org', $last->getTo()[0]->getAddress());
    }

    public function testDirectMessageAnsweredByEmail(): void
    {
        $this->enable();
        $message = (new Message(MessageType::Internal))->setAuthor($this->member)->setFrom($this->member->getEmail(), $this->member->getName())
            ->setSubject('Kassenbericht')->setBody('Hast du ihn?');
        $member = $this->em()->find(User::class, $this->member->getId());
        $admin = $this->em()->find(User::class, $this->admin->getId());
        self::assertNotNull($member);
        self::assertNotNull($admin);
        $message->setAuthor($member)->addRecipientUser($admin);
        $this->em()->persist($message);
        $this->em()->flush();

        $address = static::getContainer()->get(MailReplyAddresses::class)->address($admin, MailReplyKind::DirectMessage, (int) $message->getId());
        self::assertNotNull($address);
        $this->sync($this->raw($address, 'Ja, schicke ich dir.'));

        $this->em()->clear();
        $answer = $this->em()->getRepository(Message::class)->findOneBy(['subject' => 'Re: Kassenbericht']);
        self::assertNotNull($answer);
        self::assertSame('Ja, schicke ich dir.', $answer->getTextBody());
        self::assertSame(['anna@example.org'], array_map(static fn (User $u): string => $u->getEmail(), $answer->getRecipientUsers()->toArray()));
    }

    public function testForumNotificationAnsweredByEmailBecomesAReply(): void
    {
        $settings = (new PublicSettings($this->org))->setSlug('sev-test')->setForumEnabled(true);
        $category = (new CommunityCategory($this->org))->setName('Allgemein')->setSlug('allgemein');
        $this->em()->persist($settings);
        $this->em()->persist($category);
        $this->em()->flush();
        $parent = $this->createUser('mama@example.net', 'Mia Mama');
        $context = static::getContainer()->get(CommunityContext::class);
        $context->join($settings, $parent, 'mia', null)->setTrustLevel(1)->setEmail(NotificationEmail::Instant);
        $context->join($settings, $this->admin, 'eva', null)->setTrustLevel(1);
        $this->em()->flush();
        $this->enable();

        $this->login($parent);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/thema/neu');
        $this->client->submit($crawler->selectButton('Thema eröffnen')->form(['topic[title]' => 'Laternenfest', 'topic[body]' => 'Wann ist das Laternenfest?']));
        $this->login($this->admin);
        $topic = $this->em()->getRepository(CommunityTopic::class)->findOneBy(['title' => 'Laternenfest']);
        self::assertNotNull($topic);
        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        $this->client->submit($crawler->filter('form[action$="/antworten"]')->form(['reply[body]' => 'Am 11. November.']));

        self::assertSame(1, static::getContainer()->get(CommunityMailer::class)->sendDue(new \DateTimeImmutable('+10 minutes')));
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('mama@example.net', $email->getTo()[0]->getAddress());
        $replyTo = $email->getReplyTo()[0]->getAddress();

        $this->sync($this->raw($replyTo, "Danke, wir kommen!\n\nOn Sat, Dec 19, 2026 at 9:00 AM Rokoso <system@rokoso.de> wrote:\n> Eva answered", 'mama@example.net'));
        $this->em()->clear();
        $posts = $this->em()->getRepository(CommunityPost::class)->findBy(['topic' => $topic->getId()], ['number' => 'ASC']);
        self::assertCount(3, $posts);
        self::assertSame('Danke, wir kommen!', $posts[2]->getBody());
        self::assertSame('mia', $posts[2]->getAuthor()?->getUsername());
        self::assertSame(2, $posts[2]->getReplyTo());
    }
}
