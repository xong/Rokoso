<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AgendaItem;
use App\Entity\CalendarItem;
use App\Entity\Meeting;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\User;
use App\Enum\MeetingStatus;
use App\Enum\NotificationType;
use App\Enum\OrganizationRole;
use App\Tests\AppTestCase;
use Symfony\Component\Mime\Email;

/**
 * What happens around the plan of a meeting: agenda from another meeting, moving, cancelling, preparing the minutes.
 */
final class MeetingChangesTest extends AppTestCase
{
    private User $admin;
    private User $member;
    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->member = $this->createUser();
        $this->org = $this->createOrganization($this->admin);
        $this->org->addMember($this->member, OrganizationRole::Member);
        $this->em()->flush();
    }

    private function meeting(string $title = 'Vorstandssitzung', string $start = '+14 days 19:00'): Meeting
    {
        $meeting = (new Meeting($this->org, $this->admin))->setTitle($title)->setStartsAt(new \DateTimeImmutable($start))->setLocation('Rathaus');
        $this->em()->persist($meeting);
        $this->em()->flush();

        return $meeting;
    }

    private function item(Meeting $meeting, string $title): AgendaItem
    {
        $meeting->addAgendaItem($item = (new AgendaItem($meeting))->setTitle($title)->setDurationMinutes(15)->setDescription('Worum es geht'));
        $this->em()->flush();

        return $item;
    }

    private function reload(Meeting $meeting): Meeting
    {
        $this->em()->clear();
        $meeting = $this->em()->find(Meeting::class, $meeting->getId());
        self::assertNotNull($meeting);

        return $meeting;
    }

    /** @return list<NotificationType> */
    private function notificationTypes(User $user): array
    {
        return array_map(static fn (Notification $n): NotificationType => $n->getType(),
            $this->em()->getRepository(Notification::class)->findBy(['recipient' => $user->getId()], ['id' => 'ASC']));
    }

    public function testAgendaIsFilledFromAnotherMeetingAndAList(): void
    {
        $old = $this->meeting('Sitzung Mai', '-30 days 19:00');
        $this->item($old, 'Begrüßung')->setMinutes('Alle da.');
        $this->em()->flush();
        $new = $this->meeting();
        $foreign = new Meeting($this->createOrganization($this->createUser('x@example.org', 'Xaver'), 'Andere'), $this->admin);
        $foreign->setTitle('Geheim')->setStartsAt(new \DateTimeImmutable('+1 day'))->addAgendaItem((new AgendaItem($foreign))->setTitle('Geheim'));
        $this->em()->persist($foreign);
        $this->em()->flush();

        $this->login($this->admin);
        $this->client->request('GET', '/meetings/'.$new->getId());
        $this->client->submitForm('Hinzufügen', ['from' => (string) $old->getId(), 'titles' => "TOP 2: Schulwege\n3. Haushalt\n\n- Verschiedenes"]);
        self::assertResponseRedirects();
        $agenda = $this->reload($new)->getAgenda();
        self::assertSame(['Begrüßung', 'Schulwege', 'Haushalt', 'Verschiedenes'], array_map(static fn (AgendaItem $i): string => $i->getTitle(), $agenda));
        $first = $agenda[0];
        self::assertSame(15, $first->getDurationMinutes());
        self::assertSame('Worum es geht', $first->getDescription());
        self::assertSame('', (string) $first->getMinutes(), 'the minutes belong to the old meeting');

        // only a list, without a source
        $this->client->request('GET', '/meetings/'.$new->getId());
        $this->client->submitForm('Hinzufügen', ['titles' => '2027 planen']);
        self::assertResponseRedirects();
        self::assertCount(5, $this->reload($new)->getAgenda());

        // agendas of other organizations are out of reach
        $crawler = $this->client->request('GET', '/meetings/'.$new->getId());
        $form = $crawler->selectButton('Hinzufügen')->form();
        $this->client->request('POST', $form->getUri(), ['from' => (string) $foreign->getId()] + $form->getPhpValues());
        self::assertCount(5, $this->reload($new)->getAgenda());
    }

    public function testPostponedItemsAreTakenOverIntoTheNextMeeting(): void
    {
        $old = $this->meeting('Sitzung Mai', '-30 days 19:00');
        $this->item($old, 'Begrüßung');
        $paths = $this->item($old, 'Schulwege');
        $budget = $this->item($old, 'Haushalt');
        $new = $this->meeting();

        $this->login($this->admin);
        $this->client->request('GET', '/meetings/'.$new->getId());
        self::assertSelectorNotExists('form[action$="/agenda/carry"]');

        // while writing the minutes …
        $this->client->request('GET', '/meetings/'.$old->getId().'/minutes');
        $this->client->submitForm('Speichern', ['postponed['.$paths->getId().']' => '1', 'minutes['.$paths->getId().']' => 'Keine Zeit mehr.']);
        self::assertResponseRedirects();
        // … or in the menu of the item
        $crawler = $this->client->request('GET', '/meetings/'.$old->getId());
        self::assertCount(1, $crawler->filter('#agenda-'.$paths->getId().' .badge:contains("vertagt")'));
        $this->client->submit($crawler->filter('#agenda-'.$budget->getId().' form[action$="/postpone"]')->form());
        self::assertResponseRedirects();

        $crawler = $this->client->request('GET', '/meetings/'.$new->getId());
        self::assertSame([(string) $paths->getId(), (string) $budget->getId()], $crawler->filter('input[name="items[]"]')->extract(['value']));
        $this->client->request('POST', '/meetings/'.$new->getId().'/agenda/carry', [
            '_token' => $crawler->filter('form[action$="/agenda/carry"] input[name="_token"]')->attr('value'), 'items' => [$paths->getId()], 'action' => 'add',
        ]);
        self::assertResponseRedirects();
        $agenda = $this->reload($new)->getAgenda();
        self::assertCount(1, $agenda);
        self::assertSame('Schulwege', $agenda[0]->getTitle());
        self::assertNull($agenda[0]->getMinutes());
        self::assertSame($paths->getId(), $agenda[0]->getCarriedFrom()?->getId());

        // the other one stays on offer until somebody declines it
        $crawler = $this->client->request('GET', '/meetings/'.$new->getId());
        self::assertSelectorTextContains('#agenda', 'Vertagt aus Sitzung Mai');
        self::assertCount(1, $crawler->filter('input[name="items[]"]'));
        $this->client->submitForm('Nicht mehr anbieten');
        $this->client->request('GET', '/meetings/'.$new->getId());
        self::assertSelectorNotExists('form[action$="/agenda/carry"]');
        $this->client->request('GET', '/meetings/'.$old->getId().'/print');
        self::assertSelectorTextContains('main', 'Vertagt auf die nächste Sitzung.');
    }

    public function testCancelledMeetingPassesOnItsAgenda(): void
    {
        $cancelled = $this->meeting('Sitzung Juni', '+5 days 19:00');
        $this->item($cancelled, 'Schulwege');
        $cancelled->cancel();
        $next = $this->meeting('Sitzung Juli', '+35 days 19:00');
        $foreign = new Meeting($this->createOrganization($this->createUser('x@example.org', 'Xaver'), 'Andere'), $this->admin);
        $foreign->setTitle('Geheim')->setStartsAt(new \DateTimeImmutable('+1 day'))->addAgendaItem((new AgendaItem($foreign))->setTitle('Geheim')->setPostponed(true));
        $this->em()->persist($foreign);
        $this->em()->flush();

        $this->login($this->admin);
        $this->client->request('GET', '/meetings/'.$next->getId());
        self::assertSelectorTextContains('form[action$="/agenda/carry"]', 'Schulwege');
        self::assertSelectorTextNotContains('form[action$="/agenda/carry"]', 'Geheim');
        // copying the whole agenda counts as taking over
        $this->client->submitForm('Hinzufügen', ['from' => (string) $cancelled->getId()]);
        $this->client->request('GET', '/meetings/'.$next->getId());
        self::assertSelectorNotExists('form[action$="/agenda/carry"]');

        $this->login($this->member);
        $this->client->request('GET', '/meetings/'.$next->getId());
        self::assertSelectorNotExists('form[action$="/agenda/carry"]');
    }

    public function testNewMeetingAfterAnExistingOne(): void
    {
        $old = $this->meeting('Vorstandssitzung', '-30 days 18:30');
        $this->item($old, 'Begrüßung');
        $this->login($this->admin);
        $this->client->request('GET', '/meetings/new?from='.$old->getId());
        self::assertInputValueSame('meeting_form[title]', 'Vorstandssitzung');
        self::assertInputValueSame('meeting_form[location]', 'Rathaus');
        $this->client->submitForm('Speichern', ['meeting_form[startsAt]' => new \DateTimeImmutable('+30 days 18:30')->format('Y-m-d\TH:i')]);
        self::assertResponseRedirects();
        $this->em()->clear();
        $meetings = $this->em()->getRepository(Meeting::class)->findBy([], ['id' => 'ASC']);
        self::assertCount(2, $meetings);
        self::assertCount(1, $meetings[1]->getAgenda());
        self::assertSame(MeetingStatus::Planned, $meetings[1]->getStatus());
    }

    public function testMovedMeetingIsAnnouncedAgain(): void
    {
        $this->createMailAccount($this->org);
        $meeting = $this->meeting();
        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/meetings/'.$meeting->getId());
        $this->client->submit($crawler->selectButton('Einladung verschicken')->form());

        $meeting = $this->reload($meeting);
        self::assertFalse($meeting->hasUnannouncedChange());
        $meeting->setLocation('Aula');
        $this->em()->flush();
        $crawler = $this->client->request('GET', '/meetings/'.$meeting->getId());
        self::assertSelectorTextContains('main [role="note"]', 'Rathaus');
        $this->client->submit($crawler->selectButton('Änderung mitteilen')->form());
        self::assertResponseRedirects();
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertStringContainsString('Aula', (string) $email->getTextBody());
        self::assertSame([NotificationType::Meeting, NotificationType::MeetingChanged], $this->notificationTypes($this->member));
        self::assertFalse($this->reload($meeting)->hasUnannouncedChange());
    }

    public function testCancelledMeetingTellsEveryoneAndCanBeReinstated(): void
    {
        $this->createMailAccount($this->org);
        $meeting = $this->meeting()->setGuestEmails('gast@example.org');
        $this->em()->flush();
        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/meetings/'.$meeting->getId());
        $this->client->submit($crawler->selectButton('Einladung verschicken')->form());

        $this->client->request('GET', '/meetings/'.$meeting->getId().'/cancel');
        self::assertSelectorTextContains('main', 'per E-Mail über sev@example.org');
        $this->client->submitForm('Sitzung absagen', ['reason' => 'Vorsitz krank']);
        self::assertResponseRedirects();
        $messages = self::getMailerMessages();
        $recipients = [];
        foreach ($messages as $message) {
            self::assertInstanceOf(Email::class, $message);
            $recipients[] = $message->getTo()[0]->getAddress();
            self::assertStringContainsString('Vorsitz krank', (string) $message->getTextBody());
            self::assertStringContainsString('STATUS:CANCELLED', $message->getAttachments()[0]->getBody());
        }
        self::assertContains('gast@example.org', $recipients);
        self::assertContains('anna@example.org', $recipients);
        self::assertContains(NotificationType::MeetingCancelled, $this->notificationTypes($this->member));

        $meeting = $this->reload($meeting);
        self::assertTrue($meeting->isCancelled());
        $this->client->request('GET', '/meetings/'.$meeting->getId());
        self::assertSelectorTextContains('main', 'Vorsitz krank');
        // nobody is asked for an answer or reminded any more
        $this->login($this->member);
        $this->client->request('GET', '/');
        self::assertSelectorTextNotContains('main', 'Deine Antwort fehlt');

        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/meetings/'.$meeting->getId());
        $this->client->submit($crawler->filter('form[action$="/reinstate"]')->form());
        self::assertResponseRedirects();
        $meeting = $this->reload($meeting);
        self::assertFalse($meeting->isCancelled());
        self::assertSame(MeetingStatus::Planned, $meeting->getStatus(), 'has to be announced again');
        $event = $this->em()->getRepository(CalendarItem::class)->findOneBy([]);
        self::assertSame('Vorstandssitzung', $event?->getTitle());
    }

    public function testOnlyManagersCancel(): void
    {
        $meeting = $this->meeting();
        $this->login($this->member);
        $this->client->request('GET', '/meetings/'.$meeting->getId().'/cancel');
        self::assertResponseStatusCodeSame(403);
    }

    public function testPreparingTheMinutesDoesNotCloseTheAnswers(): void
    {
        $meeting = $this->meeting();
        $item = $this->item($meeting, 'Schulwege');
        $this->login($this->admin);
        $this->client->request('GET', '/meetings/'.$meeting->getId().'/minutes');
        $this->client->submitForm('Speichern', ['minutes['.$item->getId().']' => 'Stichpunkte vorab']);
        self::assertResponseRedirects();
        $meeting = $this->reload($meeting);
        self::assertSame(MeetingStatus::Planned, $meeting->getStatus());
        self::assertTrue($meeting->isOpenForResponses());

        // nor can minutes of a meeting still to come be approved
        $this->client->request('GET', '/meetings/'.$meeting->getId());
        self::assertSelectorNotExists('button:contains("Protokoll genehmigen")');
    }

    public function testApprovedMinutesLockAgendaAndAttendance(): void
    {
        $meeting = $this->meeting('Sitzung', '-1 day 19:00');
        $item = $this->item($meeting, 'Schulwege');
        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/meetings/'.$meeting->getId().'/minutes');
        $this->client->submit($crawler->selectButton('Speichern')->form());
        $crawler = $this->client->request('GET', '/meetings/'.$meeting->getId());
        $this->client->submit($crawler->selectButton('Protokoll genehmigen')->form());

        foreach (['/attendance', '/minutes', '/edit'] as $page) {
            $this->client->request('GET', '/meetings/'.$meeting->getId().$page);
            self::assertResponseRedirects('/meetings/'.$meeting->getId(), message: $page);
        }
        $this->client->request('GET', '/meetings/'.$meeting->getId());
        self::assertSelectorNotExists('a[href="/meetings/'.$meeting->getId().'/attendance"]');
        self::assertSelectorNotExists('form[action$="/agenda/fill"]');
        self::assertNotNull($this->em()->find(AgendaItem::class, $item->getId()));
    }
}
