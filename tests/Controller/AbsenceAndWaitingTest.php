<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\MailAccount;
use App\Entity\Membership;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\User;
use App\Enum\MessageEventType;
use App\Enum\MessageFolder;
use App\Enum\NotificationType;
use App\Enum\OrganizationRole;
use App\Tests\AppTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * "Ich bin bis … abwesend" with a deputy, and requests that wait three days without an answer.
 */
final class AbsenceAndWaitingTest extends AppTestCase
{
    private User $admin;
    private User $kim;
    private User $bert;
    private Organization $org;
    private MailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->kim = $this->createUser('kim@example.org', 'Kim Kollegin');
        $this->bert = $this->createUser('bert@example.org', 'Bert Beispiel');
        $this->org = $this->createOrganization($this->admin);
        $this->org->addMember($this->kim, OrganizationRole::Member);
        $this->org->addMember($this->bert, OrganizationRole::Member);
        $this->account = $this->createMailAccount($this->org);
        $this->em()->flush();
    }

    public function testAssignmentsGoToTheDeputyWhileAway(): void
    {
        // Kim says she is away and names Bert as deputy
        $this->login($this->kim);
        $crawler = $this->client->request('GET', '/profile/away');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Speichern')->form();
        $this->client->submit($form, [
            'until' => (new \DateTimeImmutable('+5 days'))->format('Y-m-d'),
            'deputy['.$this->org->getId().']' => (string) $this->bert->getId(),
        ]);
        self::assertResponseRedirects('/profile/away');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Du bist bis');

        $message = (new Message())->setMailAccount($this->em()->find(MailAccount::class, $this->account->getId()) ?? $this->account)->setFrom('eva@example.org', 'Eva')->setSubject('Zebrastreifen')->setBody('Hallo');
        $this->em()->persist($message);
        $this->em()->flush();

        // the admin sees the absence and assigns Kim anyway: Bert gets it
        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/mail/inbox/'.$message->getId());
        self::assertSelectorTextContains('form[action$="/assignees"]', 'abwesend bis');
        $form = $crawler->filter('form[action$="/assignees"]')->form();
        $values = $form->getPhpValues();
        $values['assignees'] = [(string) $this->kim->getId()];
        $this->client->request('POST', $form->getUri(), $values);

        $this->em()->clear();
        $message = $this->em()->find(Message::class, $message->getId());
        self::assertNotNull($message);
        self::assertSame(['bert@example.org'], array_map(static fn (User $u): string => $u->getEmail(), $message->getAssignees()->toArray()));
        self::assertContains(MessageEventType::Deputy, array_map(static fn ($e) => $e->getType(), $message->getEvents()->toArray()));
        self::assertSame(1, $this->em()->getRepository(Notification::class)->count(['type' => NotificationType::Assigned, 'recipient' => $this->bert->getId()]));

        $this->client->request('GET', '/organizations/'.$this->org->getId().'/members');
        self::assertSelectorTextContains('main', 'Vertretung: Bert Beispiel');

        // back again: assignments reach Kim herself
        $this->login($this->kim);
        $crawler = $this->client->request('GET', '/profile/away');
        $this->client->submit($crawler->selectButton('Ich bin wieder da')->form());
        $this->em()->clear();
        $kim = $this->em()->find(User::class, $this->kim->getId());
        self::assertNull($kim?->getAwayUntil());
        $membership = $this->em()->getRepository(Membership::class)->findOneBy(['user' => $this->kim->getId()]);
        self::assertSame('bert@example.org', $membership?->getDeputy()?->getEmail());
    }

    public function testWaitingRequestsOnTodayAndOneReminder(): void
    {
        $old = new \DateTimeImmutable('-4 days');
        $request = $this->message('Frage zur Elternversammlung', $old, Message::PUBLIC_ID_PREFIX.'abc@example.org>');
        $assigned = $this->message('Schulweg Ost', $old, '<mail-1@example.org>')->addAssignee($this->kim);
        $answered = $this->message('Schon erledigt', $old, '<mail-2@example.org>')->addAssignee($this->kim);
        $answered->log(MessageEventType::Replied, $this->kim, 'eva@example.org');
        $this->message('Newsletter', $old, '<news@example.org>');
        $this->message('Ganz frisch', new \DateTimeImmutable('-1 day'), Message::PUBLIC_ID_PREFIX.'new@example.org>');
        $this->em()->flush();

        // admins see the contact request nobody looks after, assignees their own
        $this->login($this->admin);
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('section[aria-labelledby="waiting-today-heading"]', 'Frage zur Elternversammlung');
        self::assertSelectorTextContains('section[aria-labelledby="waiting-today-heading"]', 'niemand zuständig');
        self::assertSelectorTextNotContains('section[aria-labelledby="waiting-today-heading"]', 'Schulweg Ost');
        self::assertSelectorTextNotContains('section[aria-labelledby="waiting-today-heading"]', 'Ganz frisch');

        $this->login($this->kim);
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('section[aria-labelledby="waiting-today-heading"]', 'Schulweg Ost');
        self::assertSelectorTextNotContains('section[aria-labelledby="waiting-today-heading"]', 'Schon erledigt');
        self::assertSelectorTextNotContains('section[aria-labelledby="waiting-today-heading"]', 'Newsletter');

        // the cron reminds once
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:notify'));
        $tester->execute([]);
        $tester->execute([]);
        $reminded = array_map(static fn (Notification $n): string => $n->getRecipient()->getEmail().': '.$n->getSubject(),
            $this->em()->getRepository(Notification::class)->findBy(['type' => NotificationType::Waiting]));
        sort($reminded);
        self::assertSame(['kim@example.org: Schulweg Ost', 'owner@example.org: Frage zur Elternversammlung'], $reminded);

        // done = no longer waiting
        $assigned = $this->em()->find(Message::class, $assigned->getId());
        $assigned?->markDone($this->em()->find(User::class, $this->kim->getId()));
        $this->em()->flush();
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('section[aria-labelledby="waiting-today-heading"]');
    }

    private function message(string $subject, \DateTimeImmutable $date, string $messageId): Message
    {
        $message = (new Message())->setMailAccount($this->account)->setFolder(MessageFolder::Inbox)->setFrom('eva@example.org', 'Eva')
            ->setSubject($subject)->setBody('Hallo')->setDate($date)->setMessageIdHeader($messageId);
        $message->setThreadKey($message->deriveThreadKey());
        $this->em()->persist($message);

        return $message;
    }
}
