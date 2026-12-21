<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\CalendarItem;
use App\Entity\ForumBoard;
use App\Entity\ForumTopic;
use App\Entity\Meeting;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\Poll;
use App\Entity\PollAnswer;
use App\Entity\Resolution;
use App\Entity\User;
use App\Enum\OrganizationRole;
use App\Enum\PollKind;
use App\Poll\PollService;
use App\Tests\AppTestCase;

/**
 * Polls: open and secret votes, voting right, circular resolutions, date finding, embedding.
 */
final class PollTest extends AppTestCase
{
    private User $admin;
    private User $member;
    private Organization $org;
    private string $token = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->member = $this->createUser();
        $this->org = $this->createOrganization($this->admin);
        $this->org->addMember($this->member, OrganizationRole::Member);
        $this->em()->flush();
    }

    /**
     * @param list<string>                                                   $labels
     * @param list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable|null}> $slots
     */
    private function poll(Poll $poll, array $labels = [], array $slots = []): Poll
    {
        self::getContainer()->get(PollService::class)->create($poll, $labels, $slots, $this->admin);
        $this->em()->flush();

        return $poll;
    }

    private function reload(Poll $poll): Poll
    {
        $this->em()->clear();
        $reloaded = $this->em()->find(Poll::class, $poll->getId());
        self::assertNotNull($reloaded);

        return $reloaded;
    }

    /**
     * Votes via the form on the poll page (token from the page).
     *
     * @param array<string, mixed> $data
     */
    private function vote(Poll $poll, array $data): void
    {
        $crawler = $this->client->request('GET', '/polls/'.$poll->getId());
        $this->token = (string) $crawler->filter('form[action$="/vote"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/polls/'.$poll->getId().'/vote', ['_token' => $this->token] + $data);
    }

    private function close(Poll $poll, ?int $option = null): void
    {
        $crawler = $this->client->request('GET', '/polls/'.$poll->getId());
        $token = $crawler->filter('form[action$="/close"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/polls/'.$poll->getId().'/close', ['_token' => $token, 'option' => (string) $option]);
        self::assertResponseRedirects();
    }

    public function testCreateChoicePollAndChangeOpenVote(): void
    {
        $this->login($this->admin);
        $this->client->request('GET', '/polls/new');
        $this->client->submitForm('Abstimmung starten', [
            'poll_form[title]' => 'Termin Sommerfest',
            'poll_form[kind]' => 'choice',
            'poll_form[organization]' => (string) $this->org->getId(),
            'poll_form[options]' => "Grillen\n",
        ]);
        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('main', 'mindestens zwei Antwortmöglichkeiten');

        $this->client->submitForm('Abstimmung starten', [
            'poll_form[options]' => "Grillen\nPicknick\n\nGrillen",
        ]);
        self::assertResponseRedirects();
        $poll = $this->em()->getRepository(Poll::class)->findOneBy(['title' => 'Termin Sommerfest']);
        self::assertNotNull($poll);
        self::assertSame(['Grillen', 'Picknick'], array_map(static fn ($o) => $o->getLabel(), $poll->getOptions()));
        self::assertNotNull($this->em()->getRepository(Notification::class)->findOneBy(['recipient' => $this->member]));
        [$grill, $picnic] = $poll->getOptions();

        $this->login($this->member);
        $this->client->request('GET', '/polls');
        self::assertSelectorTextContains('main', 'Deine Stimme fehlt');
        $this->vote($poll, ['choice' => [(string) $grill->getId(), (string) $picnic->getId()]]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'genau eine Möglichkeit');

        $this->vote($poll, ['choice' => [(string) $grill->getId()]]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Anna Schulz');
        $this->vote($poll, ['choice' => [(string) $picnic->getId()]]);

        $poll = $this->reload($poll);
        self::assertCount(1, $poll->getBallots());
        [$grill, $picnic] = $poll->getOptions();
        self::assertSame(0, $grill->getScore());
        self::assertSame(1, $picnic->getScore());
        self::assertSame(PollAnswer::YES, $picnic->getAnswerOf($this->member));
    }

    public function testElectionForTwoSeatsWithAbstention(): void
    {
        $third = $this->createUser('carla@example.org', 'Carla Dritte');
        $this->org->addMember($third, OrganizationRole::Member);
        $this->em()->flush();

        $this->login($this->admin);
        $this->client->request('GET', '/polls/new?kind=election');
        self::assertSelectorExists('input[name="poll_form[secret]"][checked]');
        $this->client->submitForm('Abstimmung starten', [
            'poll_form[title]' => 'Delegierte Landeselternrat',
            'poll_form[organization]' => (string) $this->org->getId(),
            'poll_form[options]' => "Nora Neu\nPaul Stell\nRita Rot",
            'poll_form[seats]' => '2',
        ]);
        self::assertResponseRedirects();
        $poll = $this->em()->getRepository(Poll::class)->findOneBy(['title' => 'Delegierte Landeselternrat']);
        self::assertNotNull($poll);
        self::assertSame(PollKind::Election, $poll->getKind());
        self::assertTrue($poll->isSecret());
        self::assertTrue($poll->isMultiple());
        [$nora, $paul, $rita, $abstain] = $poll->getOptions();
        self::assertTrue($abstain->isAbstention());

        // too many names, or abstention together with a name, is refused
        $this->login($this->member);
        $this->vote($poll, ['choice' => [(string) $nora->getId(), (string) $paul->getId(), (string) $rita->getId()]]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'bis zu 2 Personen');
        $this->vote($poll, ['choice' => [(string) $nora->getId(), (string) $abstain->getId()]]);
        self::assertFalse($this->reload($poll)->hasVoted($this->member));
        $this->vote($poll, ['choice' => [(string) $nora->getId(), (string) $paul->getId()]]);

        $this->login($third);
        $this->vote($poll, ['choice' => [(string) $abstain->getId()]]);
        $this->login($this->admin);
        $this->vote($poll, ['choice' => [(string) $nora->getId(), (string) $rita->getId()]]);
        $this->close($poll);

        $poll = $this->reload($poll);
        self::assertSame(['Nora Neu'], array_map(static fn ($o) => $o->getLabel(), $poll->getElected()));
        self::assertTrue($poll->hasTieForLastSeat());
        $this->client->request('GET', '/polls/'.$poll->getId());
        self::assertSelectorTextContains('#election-result', 'Gewählt: Nora Neu');
        self::assertSelectorTextContains('#election-result', 'Stimmengleichheit');
        self::assertSame(['Paul Stell', 'Rita Rot'], array_map(static fn ($o) => $o->getLabel(), $poll->getTied()));
        self::assertSame(1, $poll->getOpenSeats());

        // run-off among the tied candidates for the open seat
        $this->client->submit($this->client->getCrawler()->selectButton('Stichwahl starten')->form());
        $runoff = $this->reload($poll)->getRunoff();
        self::assertNotNull($runoff);
        self::assertResponseRedirects('/polls/'.$runoff->getId());
        self::assertSame('Stichwahl: Delegierte Landeselternrat', $runoff->getTitle());
        self::assertSame(1, $runoff->getSeats());
        self::assertTrue($runoff->isSecret());
        [$runoffPaul, $runoffRita] = $runoff->getOptions();
        self::assertSame(['Paul Stell', 'Rita Rot', 'Enthaltung'], array_map(static fn ($o) => $o->getLabel(), $runoff->getOptions()));

        $this->login($this->member);
        $this->vote($runoff, ['choice' => [(string) $runoffRita->getId()]]);
        $this->login($this->admin);
        $this->vote($runoff, ['choice' => [(string) $runoffRita->getId()]]);
        $this->close($runoff);

        $poll = $this->reload($poll);
        self::assertSame(['Nora Neu', 'Rita Rot'], array_map(static fn ($o) => $o->getLabel(), $poll->getElected()));
        self::assertFalse($poll->hasTieForLastSeat());
        $this->client->request('GET', '/polls/'.$poll->getId());
        self::assertSelectorTextContains('#election-result', 'Gewählt (2): Nora Neu, Rita Rot');
        self::assertSelectorTextContains('#election-result', 'Entschieden durch die Stichwahl');

        // protocol with eligible, ballots and abstentions
        $this->client->request('GET', '/polls/'.$poll->getId().'/protocol');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Wahlprotokoll: Delegierte Landeselternrat');
        self::assertSelectorTextContains('dl', 'Abgegebene Stimmen');
        self::assertSelectorTextContains('dl', '3 (100 %)');
        self::assertSelectorTextContains('main', 'Entschieden durch die Stichwahl');
    }

    public function testLotDecidesTieAndElectedGetTheirFunction(): void
    {
        $poll = $this->poll(new Poll($this->org, $this->admin)->setKind(PollKind::Election)->setSecret(true)->setTitle('Vorsitz'), ['Anna Schulz', 'Eva Owner']);
        [$anna, $eva] = $poll->getOptions();

        $this->login($this->member);
        $this->vote($poll, ['choice' => [(string) $anna->getId()]]);
        $this->login($this->admin);
        $this->vote($poll, ['choice' => [(string) $eva->getId()]]);
        $this->close($poll);

        $crawler = $this->client->request('GET', '/polls/'.$poll->getId());
        $this->client->submit($crawler->selectButton('Los entscheiden lassen')->form());
        $poll = $this->reload($poll);
        self::assertNotNull($poll->getLotDrawnAt());
        self::assertSame('Eva Owner', $poll->getLotDrawnBy()?->getName());
        self::assertCount(1, $poll->getElected());
        $winner = $poll->getElected()[0]->getLabel();
        self::assertContains($winner, ['Anna Schulz', 'Eva Owner']);
        self::assertFalse($poll->hasTieForLastSeat());

        // no second draw, no reopening after the lot
        $crawler = $this->client->request('GET', '/polls/'.$poll->getId());
        self::assertSelectorTextContains('#election-result', 'Durch Los entschieden: '.$winner);
        self::assertCount(0, $crawler->selectButton('Los entscheiden lassen'));

        // the elected candidate gets the function in the membership (member preselected by name)
        $form = $crawler->selectButton('Funktionen eintragen')->form();
        $form['position['.$poll->getElected()[0]->getId().']'] = 'Vorsitzende';
        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->em()->clear();
        $org = $this->em()->find(Organization::class, $this->org->getId());
        self::assertNotNull($org);
        $winnerUser = 'Anna Schulz' === $winner ? $this->member : $this->admin;
        $loserUser = 'Anna Schulz' === $winner ? $this->admin : $this->member;
        self::assertSame('Vorsitzende', $org->getMembership($this->em()->find(User::class, $winnerUser->getId()) ?? $winnerUser)?->getPosition());
        self::assertNull($org->getMembership($this->em()->find(User::class, $loserUser->getId()) ?? $loserUser)?->getPosition());
    }

    public function testRankingCountsPoints(): void
    {
        $poll = $this->poll(new Poll($this->org, $this->admin)->setTitle('Schwerpunkte')->setKind(PollKind::Ranking), ['Schulweg', 'Ganztag', 'Digitales']);
        [$way, $day, $digital] = $poll->getOptions();

        $this->login($this->member);
        $this->vote($poll, ['rank' => [(int) $way->getId() => '1', (int) $day->getId() => '1', (int) $digital->getId() => '3']]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'jeden Platz genau einmal');
        $this->vote($poll, ['rank' => [(int) $way->getId() => '2', (int) $day->getId() => '1', (int) $digital->getId() => '3']]);
        $this->login($this->admin);
        $this->vote($poll, ['rank' => [(int) $way->getId() => '1', (int) $day->getId() => '2', (int) $digital->getId() => '3']]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', '5 Punkte');

        $poll = $this->reload($poll);
        self::assertSame([5, 5, 2], array_map(static fn ($o) => $o->getScore(), $poll->getOptions()));
        self::assertSame(['Schulweg', 'Ganztag', 'Digitales'], array_map(static fn ($o) => $o->getLabel(), $poll->getRanked()));
        self::assertSame(1.5, $poll->getOptions()[0]->getAverageRank());
        self::assertSame(2, $poll->getOptions()[1]->getAnswerOf($this->admin));
    }

    public function testSignupWithMaximumPerTask(): void
    {
        $this->login($this->admin);
        $this->client->request('GET', '/polls/new');
        $this->client->submitForm('Abstimmung starten', [
            'poll_form[title]' => 'Helfer Sommerfest',
            'poll_form[kind]' => 'signup',
            'poll_form[organization]' => (string) $this->org->getId(),
            'poll_form[options]' => "Kuchen backen [1]\nAufbau",
        ]);
        $poll = $this->em()->getRepository(Poll::class)->findOneBy(['title' => 'Helfer Sommerfest']);
        self::assertNotNull($poll);
        [$cake, $setup] = $poll->getOptions();
        self::assertSame(['Kuchen backen', 1], [$cake->getLabel(), $cake->getCapacity()]);
        self::assertNull($setup->getCapacity());

        $this->vote($poll, ['choice' => [(string) $cake->getId()]]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', '1 von 1');
        self::assertSelectorTextContains('main', 'Eva Owner');

        // the member sees who is in before signing up; a full task is closed
        $this->login($this->member);
        $this->client->request('GET', '/polls/'.$poll->getId());
        self::assertSelectorTextContains('main', 'Eva Owner');
        self::assertSelectorExists('input[name="choice[]"][value="'.$cake->getId().'"][disabled]');
        $this->vote($poll, ['choice' => [(string) $cake->getId(), (string) $setup->getId()]]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'inzwischen voll');
        $this->vote($poll, ['choice' => [(string) $setup->getId()]]);

        // the admin signs off from the cake, then it is free again
        $this->login($this->admin);
        $this->vote($poll, []);
        $poll = $this->reload($poll);
        self::assertSame([0, 1], array_map(static fn ($o) => $o->getScore(), $poll->getOptions()));
        self::assertFalse($poll->isSecret());
    }

    public function testPointsAreDistributedWithinTheBudget(): void
    {
        $poll = $this->poll(new Poll($this->org, $this->admin)->setTitle('Prioritäten')->setKind(PollKind::Points)->setPoints(5), ['Schulweg', 'Ganztag', 'Digitales']);
        [$way, $day, $digital] = $poll->getOptions();

        $this->login($this->member);
        $this->vote($poll, ['points' => [(int) $way->getId() => '4', (int) $day->getId() => '3']]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'höchstens 5 Punkte');
        $this->vote($poll, ['points' => [(int) $way->getId() => '4', (int) $day->getId() => '1', (int) $digital->getId() => '0']]);
        $this->login($this->admin);
        $this->vote($poll, ['points' => [(int) $day->getId() => '5']]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', '6 Punkte');
        self::assertSelectorTextContains('main', 'Anna Schulz (4)');

        $poll = $this->reload($poll);
        self::assertSame([4, 6, 0], array_map(static fn ($o) => $o->getScore(), $poll->getOptions()));
        self::assertSame(['Ganztag', 'Schulweg', 'Digitales'], array_map(static fn ($o) => $o->getLabel(), $poll->getRanked()));
    }

    public function testSecretVoteKeepsNoLinkAndCannotBeChanged(): void
    {
        $poll = $this->poll(new Poll($this->org, $this->admin)->setTitle('Vorsitz')->setSecret(true));
        [$yes] = $poll->getOptions();

        $this->login($this->member);
        $this->vote($poll, ['choice' => [(string) $yes->getId()]]);
        self::assertResponseRedirects();
        $this->client->request('GET', '/polls/'.$poll->getId());
        self::assertSelectorTextContains('main', 'bereits abgestimmt');
        self::assertSelectorTextContains('main', 'nach dem Ende');
        self::assertSelectorNotExists('form[action$="/vote"]');
        $this->client->request('POST', '/polls/'.$poll->getId().'/vote', ['_token' => $this->token, 'choice' => [(string) $yes->getId()]]);
        self::assertResponseStatusCodeSame(403);

        $poll = $this->reload($poll);
        self::assertTrue($poll->hasVoted($this->member));
        $answers = $this->em()->getRepository(PollAnswer::class)->findAll();
        self::assertCount(1, $answers);
        self::assertNull($answers[0]->getBallot());
        self::assertSame(1, $poll->getOptions()[0]->getScore());
        self::assertSame([], $poll->getOptions()[0]->getVoterNames());
    }

    public function testVotingOnlyExcludesMembersWithoutVotingRight(): void
    {
        $guest = $this->createUser('guest@example.org', 'Gabi Gast');
        $this->org->addMember($guest, OrganizationRole::Member)->setVotingRight(false);
        $this->em()->flush();
        $poll = $this->poll(new Poll($this->org, $this->admin)->setTitle('Haushalt')->setVotingOnly(true));
        self::assertNull($this->em()->getRepository(Notification::class)->findOneBy(['recipient' => $guest]));
        $open = $this->poll(new Poll($this->org, $this->admin)->setTitle('Stimmungsbild'));

        $this->login($guest);
        $this->vote($open, ['choice' => [(string) $open->getOptions()[0]->getId()]]);
        self::assertResponseRedirects();
        $this->client->request('GET', '/polls/'.$poll->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'nicht stimmberechtigt');
        $this->client->request('POST', '/polls/'.$poll->getId().'/vote', ['_token' => $this->token, 'choice' => [(string) $poll->getOptions()[0]->getId()]]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testCircularResolutionIsRecorded(): void
    {
        $poll = $this->poll(new Poll($this->org, $this->admin)->setTitle('Beitritt Bündnis')->setCircular(true)
            ->setDescription('Wir treten bei.'));
        [$yes, $no] = $poll->getOptions();
        self::assertSame(['Ja', 'Nein', 'Enthaltung'], array_map(static fn ($o) => $o->getLabel(), $poll->getOptions()));

        $this->login($this->member);
        $this->vote($poll, ['choice' => [(string) $no->getId()]]);
        $this->login($this->admin);
        $this->vote($poll, ['choice' => [(string) $yes->getId()]]);
        $this->close($poll);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'als Beschluss '.date('Y').'/1 eingetragen');

        $resolution = $this->em()->getRepository(Resolution::class)->findOneBy(['title' => 'Beitritt Bündnis']);
        self::assertNotNull($resolution);
        self::assertFalse($resolution->isAdopted());
        self::assertSame([1, 1, 0], [$resolution->getVotesYes(), $resolution->getVotesNo(), $resolution->getVotesAbstain()]);
        self::assertSame('Wir treten bei.', $resolution->getText());
        self::assertTrue($this->reload($poll)->isEnded());

        // Ended: no more votes, results visible to everyone
        $this->client->request('POST', '/polls/'.$poll->getId().'/vote', ['_token' => $this->token, 'choice' => [(string) $yes->getId()]]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/polls?ended=1');
        self::assertSelectorTextContains('main', 'Beitritt Bündnis');
    }

    public function testScheduleForMeetingMovesTheMeeting(): void
    {
        $meeting = new Meeting($this->org, $this->admin)->setTitle('Vollversammlung')->setStartsAt(new \DateTimeImmutable('+20 days 19:00'))
            ->setEndsAt(new \DateTimeImmutable('+20 days 21:00'));
        $this->em()->persist($meeting);
        $this->em()->flush();

        $this->login($this->admin);
        $this->client->request('GET', '/meetings/'.$meeting->getId());
        self::assertSelectorExists('a[href="/polls/new?meeting='.$meeting->getId().'&kind=schedule"]');
        $this->client->request('GET', '/polls/new?meeting='.$meeting->getId().'&kind=schedule');
        $this->client->submitForm('Abstimmung starten', [
            'poll_form[slot1]' => '2026-11-12T19:00',
            'poll_form[slot2]' => '2026-11-10T18:30',
            'poll_form[slotMinutes]' => '',
        ]);
        self::assertResponseRedirects();
        $poll = $this->em()->getRepository(Poll::class)->findOneBy(['meeting' => $meeting]);
        self::assertNotNull($poll);
        self::assertSame(PollKind::Schedule, $poll->getKind());
        self::assertSame('Terminfindung: Vollversammlung', $poll->getTitle());
        [$first, $second] = $poll->getOptions();
        self::assertSame('2026-11-10 18:30', $first->getStartsAt()?->format('Y-m-d H:i'));

        $this->login($this->member);
        $this->vote($poll, ['slot' => [(string) $first->getId() => '2', (string) $second->getId() => '1']]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'vielleicht: Anna Schulz');

        $this->login($this->admin);
        $this->client->request('GET', '/meetings/'.$meeting->getId());
        self::assertSelectorTextContains('main', 'Terminfindung: Vollversammlung');
        $this->close($poll, $second->getId());

        $this->em()->clear();
        $meeting = $this->em()->find(Meeting::class, $meeting->getId());
        self::assertSame('2026-11-12 19:00', $meeting?->getStartsAt()->format('Y-m-d H:i'));
        self::assertSame('2026-11-12 21:00', $meeting->getEndsAt()?->format('Y-m-d H:i'));
        $event = $this->em()->getRepository(CalendarItem::class)->findOneBy(['meeting' => $meeting]);
        self::assertSame('2026-11-12 19:00', $event?->getStartsAt()?->format('Y-m-d H:i'));
        self::assertSame($event->getId(), $this->em()->find(Poll::class, $poll->getId())?->getCalendarItem()?->getId());
    }

    public function testScheduleWithoutMeetingCreatesEvent(): void
    {
        $start = new \DateTimeImmutable('+5 days 10:00');
        $poll = $this->poll(new Poll($this->org, $this->admin)->setTitle('Ortsbegehung')->setKind(PollKind::Schedule),
            slots: [[$start, $start->modify('+2 hours')], [$start->modify('+1 day'), null]]);
        [$first] = $poll->getOptions();

        $this->login($this->member);
        $this->vote($poll, ['slot' => [(string) $first->getId() => '1']]);
        $this->login($this->admin);
        $this->close($poll, $first->getId());

        $event = $this->em()->getRepository(CalendarItem::class)->findOneBy(['title' => 'Ortsbegehung']);
        self::assertNotNull($event);
        self::assertSame($start->format('Y-m-d H:i'), $event->getStartsAt()?->format('Y-m-d H:i'));
        self::assertSame(['Anna Schulz'], array_map(static fn (User $u) => $u->getName(), $event->getParticipants()->toArray()));
    }

    public function testPollsInForumTopic(): void
    {
        $board = new ForumBoard($this->org, $this->admin)->setName('Allgemeines');
        $topic = new ForumTopic($board, $this->admin)->setTitle('Sommerfest');
        $this->em()->persist($board);
        $this->em()->persist($topic);
        $this->em()->flush();

        $this->login($this->member);
        $this->client->request('GET', '/forum/topic/'.$topic->getId());
        self::assertSelectorExists('a[href="/polls/new?topic='.$topic->getId().'"]');
        $this->client->request('GET', '/polls/new?topic='.$topic->getId());
        $this->client->submitForm('Abstimmung starten', ['poll_form[kind]' => 'decision']);
        self::assertResponseRedirects();

        $poll = $this->em()->getRepository(Poll::class)->findOneBy(['topic' => $topic]);
        self::assertSame('Sommerfest', $poll?->getTitle());
        $this->client->request('GET', '/forum/topic/'.$topic->getId());
        self::assertSelectorTextContains('main', 'Läuft');
    }

    public function testOutsiderIsForbidden(): void
    {
        $poll = $this->poll(new Poll($this->org, $this->admin)->setTitle('Intern'));
        $this->login($this->createUser('outsider@example.org', 'Otto Außen'));
        $this->client->request('GET', '/polls/'.$poll->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/polls');
        self::assertSelectorTextNotContains('main', 'Intern');
    }

    public function testManagerCorrectsRunningPollAndExtendsTheDeadline(): void
    {
        $poll = $this->poll(new Poll($this->org, $this->admin)->setTitle('Beitirtt zum Bündnis')->setDeadline(new \DateTimeImmutable('+1 day')));

        // members see the poll waiting for their vote, but cannot edit it
        $this->login($this->member);
        $this->client->request('GET', '/polls');
        self::assertSelectorTextContains('#polls-waiting', 'Deine Stimme fehlt bei 1 Abstimmung');
        $this->client->request('GET', '/polls/'.$poll->getId().'/edit');
        self::assertResponseStatusCodeSame(403);

        $this->login($this->admin);
        $this->client->request('GET', '/polls/'.$poll->getId());
        self::assertSelectorExists('#poll-more a[href$="/edit"]');
        $this->client->request('GET', '/polls/'.$poll->getId().'/edit');
        $this->client->submitForm('Speichern', [
            'poll_edit[title]' => 'Beitritt zum Bündnis',
            'poll_edit[deadline]' => '2020-01-01T18:00',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Die Frist muss in der Zukunft liegen.');

        $deadline = new \DateTimeImmutable('+7 days 18:00');
        $this->client->submitForm('Speichern', [
            'poll_edit[title]' => 'Beitritt zum Bündnis',
            'poll_edit[deadline]' => $deadline->format('Y-m-d\TH:i'),
        ]);
        self::assertResponseRedirects('/polls/'.$poll->getId());
        $poll = $this->reload($poll);
        self::assertSame('Beitritt zum Bündnis', $poll->getTitle());
        self::assertSame($deadline->format('Y-m-d H:i'), $poll->getDeadline()?->format('Y-m-d H:i'));

        // ended polls stay as they were decided
        $this->close($poll);
        $this->client->request('GET', '/polls/'.$poll->getId().'/edit');
        self::assertResponseRedirects('/polls/'.$poll->getId());
    }

    public function testNoNeedsAReasonWhenRequired(): void
    {
        $poll = $this->poll(new Poll($this->org, $this->admin)->setTitle('Neue Geschäftsordnung')->setReasonForNo(true));
        [$yes, $no] = $poll->getOptions();

        $this->login($this->member);
        $this->vote($poll, ['choice' => [(string) $no->getId()]]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Bitte begründe kurz');
        self::assertSelectorTextContains('label[for="poll-reason"]', 'bei „Nein“ Pflicht');
        self::assertCount(0, $this->reload($poll)->getBallots());

        // "Yes" needs none, "No" with a reason is accepted
        $this->vote($poll, ['choice' => [(string) $yes->getId()]]);
        self::assertCount(1, $this->reload($poll)->getBallots());
        $this->vote($poll, ['choice' => [(string) $no->getId()], 'reason' => 'Paragraf 3 ist unklar.']);
        $ballot = $this->reload($poll)->getBallot($this->member);
        self::assertSame('Paragraf 3 ist unklar.', $ballot?->getReason());
    }

    public function testPollSavedAsTemplatePrefillsANewPoll(): void
    {
        $poll = $this->poll(new Poll($this->org, $this->admin)->setTitle('Helfer Sommerfest')->setKind(PollKind::Signup)->setDescription('Wer hilft?'), ['Kuchen [3]', 'Aufbau']);

        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/polls/'.$poll->getId());
        $this->client->submit($crawler->filter('#poll-more')->selectButton('Als Vorlage speichern')->form());
        self::assertTrue($this->reload($poll)->isTemplate());

        $crawler = $this->client->request('GET', '/polls/new');
        self::assertSelectorTextContains('#poll-templates', 'Helfer Sommerfest');
        $this->client->click($crawler->filter('#poll-templates a')->link());
        self::assertSelectorTextContains('main', 'Vorlage „Helfer Sommerfest“');
        self::assertInputValueSame('poll_form[title]', 'Helfer Sommerfest');
        self::assertSame("Kuchen [3]\nAufbau", $this->client->getCrawler()->filter('textarea[name="poll_form[options]"]')->text(normalizeWhitespace: false));
        self::assertCheckboxChecked('poll_form[kind]', 'signup');

        // the original poll stays as it is; members only see the template, they cannot change it
        $this->login($this->member);
        $crawler = $this->client->request('GET', '/polls/new?template='.$poll->getId());
        self::assertInputValueSame('poll_form[title]', 'Helfer Sommerfest');
        self::assertSelectorNotExists('#poll-more');
    }
}
