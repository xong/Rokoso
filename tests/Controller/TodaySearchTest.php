<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\CalendarItem;
use App\Entity\Contact;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\WikiPage;
use App\Enum\CalendarItemType;
use App\Enum\MessageFolder;
use App\Enum\NotificationType;
use App\Tests\AppTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class TodaySearchTest extends AppTestCase
{
    public function testTodayShowsWhatNeedsAttention(): void
    {
        $user = $this->login();
        $org = $this->createOrganization($user);
        $message = (new Message())->setMailAccount($this->createMailAccount($org))->setFolder(MessageFolder::Inbox)
            ->setFrom('eva@example.org', 'Eva')->setSubject('Bitte um Rückruf')->setBody('Hallo')
            ->addAssignee($user);
        $task = (new CalendarItem($user))->setType(CalendarItemType::Task)->setTitle('Protokoll schreiben')
            ->setOrganization($org)->setStartsAt(new \DateTimeImmutable('-2 days'))->addAssignee($user);
        $later = (new CalendarItem($user))->setType(CalendarItemType::Task)->setTitle('Jahresbericht')
            ->setOrganization($org)->setStartsAt(new \DateTimeImmutable('+30 days'))->addAssignee($user);
        $event = (new CalendarItem($user))->setTitle('Vorstandstreffen')->setOrganization($org)
            ->setStartsAt(new \DateTimeImmutable('tomorrow 18:00'));
        $mention = new Notification($user, NotificationType::Mentioned, 'Du wurdest im Forum erwähnt', '/forum');
        foreach ([$message, $task, $later, $event, $mention] as $entity) {
            $this->em()->persist($entity);
        }
        $this->em()->flush();

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('section[aria-labelledby="today-messages"]', 'Bitte um Rückruf');
        self::assertSelectorTextContains('section[aria-labelledby="today-tasks"]', 'Protokoll schreiben');
        self::assertSelectorTextContains('section[aria-labelledby="today-tasks"]', 'Überfällig');
        self::assertSelectorTextNotContains('section[aria-labelledby="today-tasks"]', 'Jahresbericht');
        self::assertSelectorTextContains('section[aria-labelledby="today-events"]', 'Vorstandstreffen');
        self::assertSelectorTextContains('section[aria-labelledby="today-mentions"]', 'erwähnt');
        self::assertSelectorTextContains('section[aria-labelledby="today-polls"]', 'Keine laufenden Abstimmungen');
        // Command palette and shortcut help are part of every app page
        self::assertSelectorExists('dialog#command-palette input[role="combobox"][aria-controls="palette-list"]');
        self::assertSelectorExists('dialog#shortcuts-dialog');
    }

    public function testSearchFindsOnlyVisibleContent(): void
    {
        $user = $this->login();
        $org = $this->createOrganization($user);
        $other = $this->createOrganization($this->createUser('eve@example.org', 'Eve'), 'Fremder Verein');

        $page = (new WikiPage($org))->setTitle('Schulwegplan erstellen')->setBody('Anleitung');
        $hidden = (new WikiPage($other))->setTitle('Schulwegplan geheim')->setBody('Intern');
        $contact = (new Contact($user))->setOrganization($org)->setFirstName('Paula')->setLastName('Schulweg');
        $message = (new Message())->setMailAccount($this->createMailAccount($org))->setFolder(MessageFolder::Inbox)
            ->setFrom('eva@example.org', 'Eva')->setSubject('Frage zum Schulweg')->setBody('Hallo');
        $event = (new CalendarItem($user))->setTitle('Begehung Schulweg')->setOrganization($org);
        foreach ([$page, $hidden, $contact, $message, $event] as $entity) {
            $this->em()->persist($entity);
        }
        $this->em()->flush();

        $this->client->request('GET', '/search?q=Schulweg');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'Treffer');
        self::assertSelectorTextContains('section[aria-labelledby="search-wiki"]', 'Schulwegplan erstellen');
        self::assertSelectorTextNotContains('main', 'Schulwegplan geheim');
        self::assertSelectorTextContains('section[aria-labelledby="search-contacts"]', 'Paula');
        self::assertSelectorTextContains('section[aria-labelledby="search-messages"]', 'Frage zum Schulweg');
        self::assertSelectorTextContains('section[aria-labelledby="search-events"]', 'Begehung Schulweg');

        $this->client->request('GET', '/search?q=x');
        self::assertSelectorTextContains('[role=status]', 'mindestens zwei Zeichen');

        $this->client->request('GET', '/search?q=Nirgendwo');
        self::assertSelectorTextContains('[role=status]', 'Keine Treffer');

        // typos: the closest word of a visible title is searched instead, never words of hidden content
        $this->client->request('GET', '/search?q=Schulwegplna');
        self::assertSelectorTextContains('[role=status]', 'Nichts gefunden – ein Treffer für „Schulwegplan“.');
        self::assertSelectorTextContains('section[aria-labelledby="search-wiki"]', 'Schulwegplan erstellen');
        $this->client->request('GET', '/search?q=Schulwegplna&exakt=1');
        self::assertSelectorTextContains('[role=status]', 'Keine Treffer');
        $this->client->request('GET', '/search?q=geheimm');
        self::assertSelectorTextContains('[role=status]', 'Keine Treffer');
    }

    public function testResultsShowWhereTheHitIs(): void
    {
        $user = $this->login();
        $org = $this->createOrganization($user);
        $message = (new Message())->setMailAccount($this->createMailAccount($org))->setFolder(MessageFolder::Inbox)
            ->setFrom('eva@example.org', 'Eva')->setSubject('Protokoll')->setBody(str_repeat('Lorem ipsum ', 30).'der <b>Zebrastreifen</b> vor der Schule '.str_repeat('dolor sit ', 30));
        $page = (new WikiPage($org))->setTitle('Verkehr')->setBody("## Wünsche\n\n- ein **Zebrastreifen** am [Markt](https://example.org)\n- Tempo 30");
        $event = (new CalendarItem($user))->setTitle('Begehung')->setOrganization($org)->setDescription('Treffpunkt Zebrastreifen');
        foreach ([$message, $page, $event] as $entity) {
            $this->em()->persist($entity);
        }
        $this->em()->flush();

        $crawler = $this->client->request('GET', '/search?q=zebrastreifen');
        $snippet = $crawler->filter('section[aria-labelledby="search-messages"] [data-test="text-snippet"]');
        self::assertStringContainsString('der <b>Zebrastreifen</b> vor der Schule', $snippet->text(), 'text of others stays text');
        self::assertStringStartsWith('…', $snippet->text());
        self::assertSame('Zebrastreifen', $snippet->filter('mark')->text());
        self::assertSame('Wünsche ein Zebrastreifen am Markt Tempo 30', $crawler->filter('section[aria-labelledby="search-wiki"] [data-test="text-snippet"]')->text());
        self::assertSelectorTextContains('section[aria-labelledby="search-events"] [data-test="text-snippet"]', 'Treffpunkt Zebrastreifen');

        // several words: emails are found when each of them occurs somewhere
        $crawler = $this->client->request('GET', '/search?q='.urlencode('Protokoll Schule'));
        self::assertSame(['Protokoll', 'Schule'], $crawler->filter('section[aria-labelledby="search-messages"] mark')->each(static fn (Crawler $m): string => $m->text()));
    }

    public function testCountsAreReturnedAsJson(): void
    {
        $user = $this->login();
        $org = $this->createOrganization($user);
        $message = (new Message())->setMailAccount($this->createMailAccount($org))->setFolder(MessageFolder::Inbox)
            ->setFrom('eva@example.org', 'Eva')->setSubject('Neu')->setBody('Hallo');
        $this->em()->persist($message);
        $this->em()->persist(new Notification($user, NotificationType::Mentioned, 'Erwähnt', '/'));
        $this->em()->flush();

        $this->client->request('GET', '/counts');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $counts = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(['inbox' => 1, 'forum' => 0, 'notifications' => 1, 'confidential' => 0, 'community' => 0], $counts);

        $this->client->request('GET', '/');
        self::assertSelectorExists('[data-live-count="inbox"]:not([hidden])');
        self::assertSelectorExists('[data-live-count="forum"][hidden]');
    }
}
