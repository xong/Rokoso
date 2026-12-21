<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AgendaItem;
use App\Entity\CalendarItem;
use App\Entity\Meeting;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\Poll;
use App\Entity\PollOption;
use App\Entity\Resolution;
use App\Entity\User;
use App\Enum\MeetingAnswer;
use App\Enum\MeetingStatus;
use App\Enum\NotificationType;
use App\Enum\OrganizationRole;
use App\Enum\ResolutionProgress;
use App\Notification\WeekAhead;
use App\Poll\PollService;
use App\Tests\AppTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Before and after a meeting: answers with deputy, expected quorum, meeting pack and mode,
 * poll reminders and reasons, implementation of resolutions.
 */
final class MeetingFollowUpTest extends AppTestCase
{
    private User $admin;
    private User $member;
    private User $third;
    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->member = $this->createUser();
        $this->third = $this->createUser('bert@example.org', 'Bert Beispiel');
        $this->org = $this->createOrganization($this->admin);
        $this->org->addMember($this->member, OrganizationRole::Member);
        $this->org->addMember($this->third, OrganizationRole::Member);
        $this->em()->flush();
    }

    private function meeting(): Meeting
    {
        $meeting = (new Meeting($this->org, $this->admin))->setTitle('Vollversammlung')->setStartsAt(new \DateTimeImmutable('+7 days 19:00'));
        $meeting->addAgendaItem((new AgendaItem($meeting))->setTitle('Haushalt 2027'));
        $this->em()->persist($meeting);
        $this->em()->flush();

        return $meeting;
    }

    /**
     * Posts a form found on the page by its action.
     *
     * @param array<string, mixed> $data
     */
    private function post(string $page, string $action, array $data): void
    {
        $crawler = $this->client->request('GET', $page);
        $token = (string) $crawler->filter('form[action$="'.$action.'"] input[name="_token"]')->attr('value');
        $this->client->request('POST', $action, ['_token' => $token] + $data);
    }

    public function testMembersAnswerAndAttendanceIsPrefilled(): void
    {
        $meeting = $this->meeting();
        $url = '/meetings/'.$meeting->getId();

        $this->login($this->member);
        $this->post($url, $url.'/respond', ['answer' => 'deputy', 'deputy' => 'Paula Vertretung']);
        self::assertResponseRedirects($url.'#rsvp');
        $this->login($this->third);
        $this->post($url, $url.'/respond', ['answer' => 'no']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#rsvp', 'Anna Schulz · schickt Stellvertretung (Paula Vertretung)');
        self::assertSelectorTextContains('#rsvp', 'Bert Beispiel · kommt nicht');
        // 3 with voting right, 2 needed (50 %), so far only the deputy
        self::assertSelectorTextContains('#rsvp', 'Voraussichtlich noch nicht beschlussfähig: 1 von 3');

        $this->login($this->admin);
        $this->post($url, $url.'/respond', ['answer' => 'yes']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#rsvp', 'Voraussichtlich beschlussfähig: 2 von 3');

        // withdrawing removes the answer
        $this->login($this->third);
        $this->post($url, $url.'/respond', ['answer' => '']);
        $this->em()->clear();
        $meeting = $this->em()->find(Meeting::class, $meeting->getId());
        self::assertNotNull($meeting);
        self::assertSame(MeetingAnswer::Deputy, $meeting->getResponse($this->member)?->getAnswer());
        self::assertNull($meeting->getResponse($this->third));

        // attendance list starts from the answers
        $this->login($this->admin);
        $crawler = $this->client->request('GET', $url.'/attendance');
        self::assertSelectorTextContains('main', 'Vorbefüllt aus den Antworten');
        self::assertSame('present', $crawler->filter('input[name="attendance['.$this->admin->getId().']"]:checked')->attr('value'));
        self::assertSame('excused', $crawler->filter('input[name="attendance['.$this->member->getId().']"]:checked')->attr('value'));
        self::assertSame('', $crawler->filter('input[name="attendance['.$this->third->getId().']"]:checked')->attr('value'));
        self::assertSelectorTextContains('main', 'Vertretung: Paula Vertretung');
    }

    public function testNoAnswersOnceTheMeetingWasHeld(): void
    {
        $meeting = $this->meeting();
        $url = '/meetings/'.$meeting->getId();
        $this->login($this->member);
        $crawler = $this->client->request('GET', $url);
        $token = (string) $crawler->filter('form[action$="/respond"] input[name="_token"]')->attr('value');

        $meeting->setStatus(MeetingStatus::Held);
        $this->em()->flush();
        $this->client->request('POST', $url.'/respond', ['_token' => $token, 'answer' => 'yes']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'keine Antworten mehr');
        self::assertSelectorNotExists('#rsvp');
    }

    public function testMeetingPackAndMeetingMode(): void
    {
        $meeting = $this->meeting();
        $this->login($this->member);

        $this->client->request('GET', '/meetings/'.$meeting->getId().'/pack');
        self::assertResponseIsSuccessful();
        self::assertSame('application/zip', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('vollversammlung.zip', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

        $this->client->request('GET', '/meetings/'.$meeting->getId().'/present');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Haushalt 2027');
        $this->client->request('GET', '/meetings/'.$meeting->getId().'/present?top=1');
        self::assertSelectorTextContains('h1', 'Haushalt 2027');
        // out of range: overview
        $this->client->request('GET', '/meetings/'.$meeting->getId().'/present?top=9');
        self::assertSelectorTextContains('h1', 'Haushalt 2027');

        $this->login($this->createUser('fremd@example.org'));
        $this->client->request('GET', '/meetings/'.$meeting->getId().'/pack');
        self::assertResponseStatusCodeSame(403);
    }

    private function poll(bool $secret = false, string $deadline = '+12 hours'): Poll
    {
        // without PollService::create(): its notification would suppress a second one to the same people in this process
        $poll = (new Poll($this->org, $this->admin))->setTitle('Haushalt')->setSecret($secret)->setDeadline(new \DateTimeImmutable($deadline));
        $poll->addOption((new PollOption($poll))->setLabel('Ja'))->addOption((new PollOption($poll))->setLabel('Nein'));
        $this->em()->persist($poll);
        $this->em()->flush();

        return $poll;
    }

    /** @return list<string> */
    private function reminded(): array
    {
        return array_map(static fn (Notification $n): string => $n->getRecipient()->getEmail(),
            $this->em()->getRepository(Notification::class)->findBy(['type' => NotificationType::PollReminder]));
    }

    public function testPollReminderBeforeTheDeadlineAndOnRequest(): void
    {
        $poll = $this->poll();
        self::getContainer()->get(PollService::class)->vote($poll, $this->member, [$poll->getOptions()[0]->getId() ?? 0 => 1]);
        $this->poll(deadline: '+3 days');
        $this->em()->flush();

        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:notify'));
        $tester->execute([]);
        $tester->execute([]);
        // only once, only who has not voted, only the poll ending within a day (the creator votes too)
        $reminded = $this->reminded();
        sort($reminded);
        self::assertSame(['bert@example.org', 'owner@example.org'], $reminded);

        // managers remind on demand, then not again for some hours
        $this->login($this->admin);
        $url = '/polls/'.$poll->getId();
        $this->post($url, $url.'/remind', []);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Eine Person wurde erinnert');
        self::assertSelectorNotExists('form[action$="/remind"]');
        self::assertSelectorTextContains('main', 'Zuletzt erinnert');
    }

    public function testReasonIsShownWithOpenVotesOnly(): void
    {
        $poll = $this->poll();
        $secret = $this->poll(true);
        $this->login($this->member);
        $url = '/polls/'.$poll->getId();
        $this->post($url, $url.'/vote', ['choice' => [(string) $poll->getOptions()[0]->getId()], 'reason' => 'Die Kitas brauchen das Geld.']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Begründungen');
        self::assertSelectorTextContains('main', 'Anna Schulz: Die Kitas brauchen das Geld.');

        $this->client->request('GET', '/polls/'.$secret->getId());
        self::assertSelectorNotExists('textarea[name="reason"]');
        $secret = $this->em()->find(Poll::class, $secret->getId());
        self::assertNotNull($secret);
        self::getContainer()->get(PollService::class)->vote($secret, $this->third, [$secret->getOptions()[0]->getId() ?? 0 => 1], 'geheim');
        self::assertNull($secret->getBallot($this->third)?->getReason());
    }

    public function testResolutionProgressTasksAndFollowUp(): void
    {
        $resolution = (new Resolution($this->org, $this->admin))->setNumber('2026/1')->setTitle('Zebrastreifen fordern')->setText('Wir fordern einen Zebrastreifen.');
        $this->em()->persist($resolution);
        $this->em()->flush();
        $url = '/resolutions/'.$resolution->getId();

        // every member keeps the implementation up to date
        $this->login($this->member);
        $this->post($url, $url.'/progress', ['progress' => 'in_progress', 'note' => 'Brief an die Stadt ist raus.', 'follow_up' => new \DateTimeImmutable('+3 days')->format('Y-m-d')]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'in Umsetzung');
        self::assertSelectorTextContains('main', 'Brief an die Stadt ist raus.');

        $week = self::getContainer()->get(WeekAhead::class)->for($this->member, new \DateTimeImmutable());
        self::assertSame(['2026/1 Zebrastreifen fordern'], array_column($week['followups'], 'title'));

        // task for the implementation, linked back
        $this->client->request('GET', '/calendar/new?type=task&resolution='.$resolution->getId());
        $this->client->submitForm('Speichern');
        $task = $this->em()->getRepository(CalendarItem::class)->findOneBy(['title' => 'Zebrastreifen fordern']);
        self::assertNotNull($task);
        self::assertSame($resolution->getId(), $task->getResolution()?->getId());
        $this->client->request('GET', $url);
        self::assertSelectorExists('a[href="/calendar/item/'.$task->getId().'"]');

        // done: no more follow-up; list filter
        $this->post($url, $url.'/progress', ['progress' => 'done', 'note' => '', 'follow_up' => '']);
        $this->em()->clear();
        $resolution = $this->em()->find(Resolution::class, $resolution->getId());
        self::assertSame(ResolutionProgress::Done, $resolution?->getProgress());
        self::assertNull($resolution->getFollowUpOn());
        $this->client->request('GET', '/resolutions?progress=done');
        self::assertSelectorTextContains('aside, main', 'Zebrastreifen fordern');
        $this->client->request('GET', '/resolutions?progress=open');
        self::assertSelectorTextNotContains('body', 'Zebrastreifen fordern');
    }
}
