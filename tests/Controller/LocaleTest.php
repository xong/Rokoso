<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\PublicSettings;
use App\Locale\Locales;
use App\Tests\AppTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * Pages for parents in English: switcher (cookie), browser language, the app itself stays German.
 */
final class LocaleTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $admin = $this->createUser('owner@example.org', 'Eva Owner');
        $org = $this->createOrganization($admin);
        $this->em()->persist(new PublicSettings($org)->setSlug('sev-test')->setInfoEnabled(true));
        $this->em()->flush();
    }

    public function testBrowserLanguageAndSwitcher(): void
    {
        $this->client->request('GET', '/p/sev-test', server: ['HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9']);
        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('footer', 'Privacy');

        // German browser: German, until English is chosen in the switcher
        $crawler = $this->client->request('GET', '/p/sev-test', server: ['HTTP_ACCEPT_LANGUAGE' => 'de-DE,de;q=0.9']);
        self::assertSelectorTextContains('footer', 'Datenschutz');
        $form = $crawler->filter('form[action="/language"]')->selectButton('English')->form();
        $this->client->submit($form);
        self::assertResponseRedirects('/p/sev-test');
        self::assertSame('en', $this->client->getCookieJar()->get(Locales::COOKIE)?->getValue());
        $this->client->followRedirect();
        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('button[aria-pressed="true"]', 'English');

        $this->client->request('GET', '/login');
        self::assertSelectorTextContains('h1', 'Working together in the parent council');
    }

    public function testFurtherLanguagesAndRightToLeft(): void
    {
        $this->client->request('GET', '/p/sev-test', server: ['HTTP_ACCEPT_LANGUAGE' => 'ar-SY,ar;q=0.9']);
        self::assertSelectorExists('html[lang="ar"][dir="rtl"]');
        self::assertSelectorTextContains('footer', 'حماية البيانات');

        $crawler = $this->client->request('GET', '/p/sev-test', server: ['HTTP_ACCEPT_LANGUAGE' => 'uk-UA,uk;q=0.9']);
        self::assertSelectorExists('html[lang="uk"][dir="ltr"]');
        $form = $crawler->filter('form[action="/language"]')->selectButton('فارسی')->form();
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorExists('html[lang="fa"][dir="rtl"]');

        // the app itself stays German and left to right
        $this->login($this->createUser('member@example.org'));
        $this->client->request('GET', '/knowledge');
        self::assertSelectorExists('html[lang="de"][dir="ltr"]');
    }

    public function testAppStaysGermanAndForeignRedirectsAreIgnored(): void
    {
        $this->client->getCookieJar()->set(new Cookie(Locales::COOKIE, 'en'));
        $this->login($this->createUser('member@example.org'));
        $this->client->request('GET', '/knowledge');
        self::assertSelectorExists('html[lang="de"]');

        $this->client->request('POST', '/language', ['locale' => 'xx', 'back' => '//evil.example']);
        self::assertResponseRedirects('/login');
        self::assertSame('en', $this->client->getCookieJar()->get(Locales::COOKIE)?->getValue());
    }
}
