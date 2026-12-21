<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Organization;
use App\Entity\WikiPage;
use App\Tests\AppTestCase;

/**
 * Menu by use ("Weitere Bereiche"), the personal menu layout and the guided tour.
 */
final class NavigationUsageTest extends AppTestCase
{
    public function testAreasWithoutContentWaitUnderMoreUntilUsed(): void
    {
        $user = $this->login();
        $org = $this->createOrganization($user);

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        // nothing created yet: the handbook waits under "Weitere Bereiche", the calendar is always in the menu
        self::assertSelectorExists('#nav-more a[href="/knowledge"]');
        self::assertSelectorNotExists('#nav-more a[href^="/calendar"]');
        self::assertSelectorExists('#main-nav a[href^="/calendar"]');

        // the current area stays in its place
        $this->client->request('GET', '/knowledge');
        self::assertSelectorNotExists('#nav-more a[href="/knowledge"]');
        self::assertSelectorExists('#main-nav a[href="/knowledge"][aria-current]');

        // once there is a page, the handbook moves into the menu
        $author = $this->reloadUser($user->getId());
        $org = $this->em()->find(Organization::class, $org->getId());
        self::assertNotNull($org);
        $page = (new WikiPage($org))->setTitle('So arbeiten wir')->setBody('Text');
        $this->em()->persist($page);
        $this->em()->persist($page->record($author));
        $this->em()->flush();
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('#nav-more a[href="/knowledge"]');
        self::assertSelectorExists('#main-nav a[href="/knowledge"]');
    }

    public function testPersonalLayoutOverridesUse(): void
    {
        $user = $this->login();
        $this->createOrganization($user);

        $crawler = $this->client->request('GET', '/profile/navigation');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[method="post"] button.btn-primary')->form();
        $this->client->submit($form, ['layout[wiki_index]' => 'show', 'layout[calendar_month]' => 'more']);
        self::assertResponseRedirects('/profile/navigation');

        $this->client->request('GET', '/');
        self::assertSelectorNotExists('#nav-more a[href="/knowledge"]');
        self::assertSelectorExists('#nav-more a[href^="/calendar"]');
        self::assertEqualsCanonicalizing(['wiki_index' => 'show', 'calendar_month' => 'more'], $this->reloadUser($user->getId())->getNavLayout());

        // reset: back to automatic
        $crawler = $this->client->request('GET', '/profile/navigation');
        $this->client->submit($crawler->selectButton('Zurücksetzen')->form());
        self::assertSame([], $this->reloadUser($user->getId())->getNavLayout());
    }

    public function testGuidedTourCanBeTakenAndDismissed(): void
    {
        $user = $this->login();
        $this->createOrganization($user);

        $crawler = $this->client->request('GET', '/');
        // with "Erste Schritte" the tour is its first entry instead of a card of its own
        self::assertSelectorNotExists('#tour-card-heading');
        self::assertSelectorTextContains('#setup-tour', 'Rundgang starten');
        $this->client->click($crawler->selectLink('Rundgang starten')->link());
        self::assertSelectorTextContains('#tour-heading', 'Willkommen bei Rokoso');
        self::assertSelectorTextContains('main', 'SEV Musterstadt');

        $this->client->request('GET', '/tour/2');
        self::assertSelectorTextContains('main', 'Kalender');
        // the handbook is unused and listed as waiting under "Weitere Bereiche"
        self::assertSelectorTextContains('main', 'Handbuch');

        $crawler = $this->client->request('GET', '/tour/4');
        self::assertSelectorTextContains('main', 'Ersten Schritte');
        $this->client->submit($crawler->selectButton('Fertig – los geht’s')->form());
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorNotExists('#setup-tour');
        self::assertNotNull($this->reloadUser($user->getId())->getTourDoneAt());

        $this->client->request('GET', '/tour/9');
        self::assertResponseRedirects('/tour');
    }

    private function reloadUser(?int $id): \App\Entity\User
    {
        $this->em()->clear();
        $user = $this->em()->find(\App\Entity\User::class, $id);
        self::assertNotNull($user);

        return $user;
    }
}
