<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Draft;
use App\Entity\MailAccount;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\User;
use App\Enum\MessageFolder;
use App\Enum\NotificationType;
use App\Enum\OrganizationRole;
use App\Mail\ComposeData;
use App\Mail\MailboxReader;
use App\Mail\MailSender;
use App\Mail\MailSynchronizer;
use App\Mail\Outbox;
use App\Mail\SmtpTransportFactory;
use App\Notification\ActivityNotifier;
use App\Repository\DraftRepository;
use App\Service\SecretBox;
use App\Tests\AppTestCase;
use App\Tests\Fake\FakeMailboxReader;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Mime\Email;

/**
 * Failed sending and undeliverable mails are noticed.
 */
final class MailDeliveryTest extends AppTestCase
{
    /** Message-ID in tests/fixtures/bounce.eml */
    private const string MESSAGE_ID = '0123456789abcdef0123456789abcdef@example.org';

    private User $user;
    private MailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser();
        $this->account = $this->createMailAccount($this->createOrganization($this->user));
        $this->login($this->user);
    }

    public function testFailedSendingIsReportedToTheSenderAndTheAdmins(): void
    {
        $this->client->disableReboot();
        self::getContainer()->set(SmtpTransportFactory::class, new SmtpTransportFactory(self::getContainer()->get(SecretBox::class), 'smtp://127.0.0.1:1'));
        $clock = new MockClock('2026-12-22 10:00:00');
        $outbox = $this->outbox($clock);
        $draft = $this->draft('eva@example.net', 'Einladung');
        $outbox->queue($draft);

        // still waiting
        $this->client->request('GET', '/mail/outbox/'.$draft->getId());
        self::assertResponseStatusCodeSame(204);

        $clock->modify('+11 seconds');
        self::assertSame(0, $outbox->sendDue());
        self::assertFalse($draft->isQueued());
        self::assertSame(0, $this->em()->getRepository(Message::class)->count([]));

        // short message on the page
        $this->client->request('GET', '/mail/outbox/'.$draft->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'wurde nicht gesendet und liegt unter „Entwürfe“');
        self::assertSelectorTextContains('body', 'Der Mailserver ist nicht erreichbar');
        self::assertSelectorExists('a[href="/mail/new?draft='.$draft->getId().'"]');

        // bell
        $notification = $this->em()->getRepository(Notification::class)->findOneBy(['recipient' => $this->user]);
        self::assertSame(NotificationType::Undelivered, $notification?->getType());
        self::assertSame('/mail/new?draft='.$draft->getId(), $notification->getUrl());
        $this->client->request('GET', '/notifications');
        self::assertSelectorTextContains('main', 'E-Mail nicht zugestellt: „Einladung“');

        // the mailbox is the cause: admins see it on "Heute" and at the account
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('[aria-labelledby="sync-heading"]', 'Versand fehlgeschlagen');
        $this->client->request('GET', '/mail-accounts/'.$this->account->getId().'/edit');
        self::assertSelectorTextContains('[role="alert"]', 'Letzter Versand fehlgeschlagen');

        // nobody else learns about the draft
        $other = $this->createUser('ben@example.org', 'Ben Berg');
        $this->account->getOrganization()->addMember($other, OrganizationRole::Member);
        $this->em()->flush();
        $this->login($other);
        $this->client->request('GET', '/mail/outbox/'.$draft->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testSentMailShowsThatTheServerAcceptedIt(): void
    {
        $this->client->disableReboot();
        $clock = new MockClock('2026-12-22 10:00:00');
        $outbox = $this->outbox($clock);
        $draft = $this->draft('eva@example.net', 'Einladung');
        $outbox->queue($draft);
        $id = $draft->getId();
        $clock->modify('+11 seconds');
        self::assertSame(1, $outbox->sendDue());

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        $sent = $this->em()->getRepository(Message::class)->findOneBy(['subject' => 'Einladung']);
        self::assertNotNull($sent);
        // the header of the mail, so that answers and delivery reports find it
        self::assertSame($email->getHeaders()->get('Message-ID')?->getBodyAsString(), '<'.$sent->getMessageIdHeader().'>');
        self::assertNotNull($this->account->getLastSentAt());

        $this->client->request('GET', '/mail/outbox/'.$id);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'der Mailserver hat die E-Mail angenommen');
        self::assertSelectorExists('a[href="/mail/sent/'.$sent->getId().'"]');

        $this->client->request('GET', '/mail/sent/'.$sent->getId());
        self::assertSelectorTextContains('main', 'Vom Mailserver angenommen am');
        self::assertSelectorNotExists('#undelivered-heading');

        // somebody else's mail
        $this->login($this->createUser('fremd@example.org', 'Fremd'));
        $this->client->request('GET', '/mail/outbox/'.$id);
        self::assertResponseStatusCodeSame(404);
    }

    public function testDeliveryReportIsNotedAtTheSentMail(): void
    {
        $sent = $this->sentMail(self::MESSAGE_ID, 'Grüße vom Vorstand');
        $this->fetch((string) file_get_contents(__DIR__.'/../fixtures/bounce.eml'));

        $sent = $this->em()->find(Message::class, $sent->getId());
        self::assertNotNull($sent);
        self::assertTrue($sent->isUndelivered());
        self::assertSame(['eva@example.net' => true, 'bert@example.net' => false], array_column($sent->getDeliveryProblems(), 'final', 'address'));
        $notification = $this->em()->getRepository(Notification::class)->findOneBy(['recipient' => $this->user]);
        self::assertSame(NotificationType::Undelivered, $notification?->getType());
        self::assertSame('/mail/sent/'.$sent->getId(), $notification->getUrl());

        $this->client->request('GET', '/mail/sent/'.$sent->getId());
        self::assertSelectorTextContains('[aria-labelledby="undelivered-heading"]', 'eva@example.net');
        self::assertSelectorTextContains('[aria-labelledby="undelivered-heading"]', 'Diese E-Mail-Adresse gibt es nicht');
        self::assertSelectorTextContains('[aria-labelledby="undelivered-heading"]', 'User unknown');
        self::assertSelectorTextContains('[aria-labelledby="delayed-heading"]', 'bert@example.net');
        // the report belongs to the conversation and stays in the inbox
        self::assertSelectorTextContains('[aria-labelledby="thread-heading"]', 'This is the mail system at host');

        $this->sentMail('other@example.org', 'Angekommen');
        $this->client->request('GET', '/mail/sent?show=undelivered');
        self::assertSelectorTextContains('main', 'Grüße vom Vorstand');
        self::assertSelectorTextNotContains('main', 'Angekommen');
        self::assertSelectorExists('[title="Nicht zugestellt"]');
    }

    public function testReportIsFoundByRecipientAndSubjectWhenTheProviderReplacedTheMessageId(): void
    {
        $sent = $this->sentMail('replaced@example.org', 'Grüße vom Vorstand');
        $this->fetch((string) file_get_contents(__DIR__.'/../fixtures/bounce.eml'));
        self::assertTrue($this->em()->find(Message::class, $sent->getId())?->isUndelivered());
    }

    public function testReportAboutAnUnknownMailChangesNothing(): void
    {
        $sent = $this->sentMail('unrelated@example.org', 'Etwas anderes');
        $this->fetch((string) file_get_contents(__DIR__.'/../fixtures/bounce.eml'));
        self::assertFalse($this->em()->find(Message::class, $sent->getId())?->isUndelivered());
        self::assertSame(0, $this->em()->getRepository(Notification::class)->count([]));
        self::assertSame(1, $this->em()->getRepository(Message::class)->count(['folder' => MessageFolder::Inbox]));
    }

    public function testReportAboutOneMailOfACircularLetter(): void
    {
        $sent = $this->sentMail(self::MESSAGE_ID, 'Rundschreiben')->setCircular(true);
        $this->em()->flush();
        $raw = str_replace(self::MESSAGE_ID, str_replace('@', '.7@', self::MESSAGE_ID), (string) file_get_contents(__DIR__.'/../fixtures/bounce.eml'));
        $this->fetch($raw);
        self::assertTrue($this->em()->find(Message::class, $sent->getId())?->isUndelivered());
    }

    private function outbox(MockClock $clock): Outbox
    {
        return new Outbox(
            self::getContainer()->get(MailSender::class),
            self::getContainer()->get(DraftRepository::class),
            $this->em(),
            new NullLogger(),
            $clock,
            self::getContainer()->get(ActivityNotifier::class),
            10,
        );
    }

    private function draft(string $to, string $subject): Draft
    {
        $data = new ComposeData();
        $data->account = $this->account;
        $data->to = $to;
        $data->subject = $subject;
        $draft = (new Draft($this->user, $this->account))->apply($data);
        $this->em()->persist($draft);

        return $draft;
    }

    private function sentMail(string $messageId, string $subject): Message
    {
        $sent = (new Message())->setMailAccount($this->account)->setFolder(MessageFolder::Sent)->setAuthor($this->user)
            ->setFrom('sev@example.org', 'SEV Musterstadt')->setSubject($subject)->setBody('Hallo')
            ->setToRecipients([['name' => 'Eva', 'address' => 'eva@example.net'], ['name' => '', 'address' => 'bert@example.net']])
            ->setMessageIdHeader($messageId)->setThreadKey($messageId);
        $this->em()->persist($sent);
        $this->em()->flush();

        return $sent;
    }

    private function fetch(string $raw): void
    {
        $reader = self::getContainer()->get(MailboxReader::class);
        self::assertInstanceOf(FakeMailboxReader::class, $reader);
        $reader->add($raw);
        self::assertSame(1, self::getContainer()->get(MailSynchronizer::class)->sync($this->account));
    }
}
