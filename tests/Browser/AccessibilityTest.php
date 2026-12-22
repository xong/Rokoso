<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\Community\CommunityContext;
use App\Community\CommunityGroups;
use App\Confidential\ConfidentialInbox;
use App\Entity\CommunityCategory;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\ContactGroup;
use App\Entity\Facility;
use App\Entity\MailAccount;
use App\Entity\PublicSettings;
use App\Enum\CommunityGroupVisibility;
use App\Enum\Feature;
use App\Enum\PublicDesign;
use App\Enum\Theme;

/**
 * Automatic accessibility check with axe-core on the main pages (light and dark theme).
 * axe-core (MPL-2.0) is not part of the project: it is downloaded once into var/ and only injected into the
 * test browser. Fails on "serious" and "critical" findings (WCAG 2.2 A/AA rules).
 */
final class AccessibilityTest extends BrowserTestCase
{
    private const string AXE_VERSION = '4.11.0';

    private const array PAGES = ['/', '/mail', '/mail/spam', '/mail/new', '/calendar', '/calendar/new?type=task', '/tasks', '/meetings', '/meetings/new', '/resolutions', '/polls', '/polls/new', '/surveys', '/forum', '/files', '/contacts', '/contacts/facilities', '/projects', '/knowledge', '/notifications', '/confidential', '/profile', '/profile/security', '/profile/notifications', '/profile/changelog', '/profile/agents', '/foren', '/organizations', '/search?q=Eltern', '/admin', '/admin/organizations', '/admin/log', '/help', '/help/rundschreiben', '/help/ki-agenten'];

    public function testMainPagesHaveNoSeriousViolations(): void
    {
        $this->client->request('GET', '/login');
        $problems = $this->check('/login');

        $user = $this->createUser();
        $user->setPlatformAdmin(true);
        $organization = $this->createOrganization($user);
        $organization->getMembership($user)?->setConfidant(true);
        $organization->enableFeature(Feature::Agents);
        $account = (new MailAccount($organization))->setName('Postfach')->setEmailAddress(uniqid('a11y-').'@example.org')->setSenderName('SEV')
            ->setImapHost('imap.example.org')->setImapUsername('sev')->setSmtpHost('smtp.example.org');
        $settings = (new PublicSettings($organization))->setSlug(uniqid('a11y-'))->setConfidentialEnabled(true)
            ->setInfoEnabled(true)->setIntro('Willkommen bei der **Stadtelternvertretung**.')->setContactEnabled(true)->setContactAccount($account)->setSubscribeEnabled(true)
            ->setForumEnabled(true);
        $this->em()->persist($account);
        $category = (new CommunityCategory($organization))->setName('Allgemein')->setSlug('allgemein')->setDescription('Fragen und Austausch');
        $this->em()->persist($category);
        $this->em()->persist((new ContactGroup($organization))->setName('Rundbrief')->setPublicSubscribe(true));
        $this->em()->persist((new Facility($organization))->setName('Kita Sonnenschein')->setDistrict('Nord'));
        $this->em()->persist($settings);
        $this->em()->flush();
        static::getContainer()->get(ConfidentialInbox::class)->open($settings, 'Vorfall', 'Vertrauliche Nachricht', null);

        $this->client->request('GET', '/p/'.$settings->getSlug().'/confidential');
        $problems = [...$problems, ...$this->check('/p/…/confidential')];
        foreach (['forum', 'forum/kategorien', 'forum/registrieren', 'forum/anmelden'] as $path) {
            $this->client->request('GET', '/p/'.$settings->getSlug().'/'.$path);
            $problems = [...$problems, ...$this->check('/p/…/'.$path)];
        }
        // public start page in every design and color scheme (with the contact and subscription forms)
        foreach (PublicDesign::cases() as $design) {
            foreach ([Theme::Light, Theme::Dark] as $scheme) {
                $settings->setDesign($design)->setScheme($scheme);
                $this->em()->flush();
                $this->client->request('GET', '/p/'.$settings->getSlug());
                $this->client->waitFor('main');
                $problems = [...$problems, ...$this->check(\sprintf('/p/… (%s, %s)', $design->value, $scheme->value))];
            }
        }
        $this->login($user);
        foreach (['forum/beitreten', 'forum/moderation', 'forum/moderation/mitglieder', 'forum/moderation/kategorien/neu'] as $path) {
            $this->client->request('GET', '/p/'.$settings->getSlug().'/'.$path);
            $problems = [...$problems, ...$this->check('/p/…/'.$path)];
        }
        // topic view with timeline and docked editor (closed and open)
        $member = static::getContainer()->get(CommunityContext::class)->join($settings, $user, uniqid('a11y'), null);
        $topic = (new CommunityTopic($category, $member))->setTitle('Ganztag an der Grundschule');
        $this->em()->persist($topic);
        for ($i = 1; $i <= 3; ++$i) {
            $post = (new CommunityPost($topic, $member))->setBody('Beitrag **'.$i.'** im Thema.')->setNumber($topic->nextNumber());
            $this->em()->persist($post->setReplyTo($i > 1 ? 1 : null));
        }
        $topic->setHighestNumber(3)->setPostCount(3);
        $this->em()->flush();
        foreach ([Theme::Light, Theme::Dark] as $scheme) {
            $settings->setScheme($scheme);
            $this->em()->flush();
            $this->client->request('GET', '/p/'.$settings->getSlug().'/forum/t/'.$topic->getId().'/2');
            $this->client->waitFor('[data-community-topic-target="list"]');
            $problems = [...$problems, ...$this->check('/p/…/forum/t/… ('.$scheme->value.')')];
            $this->client->executeScript('document.querySelector(\'[data-action~="community-composer#replyTopic"]\').click()');
            $this->client->waitForAttributeToContain('[data-community-composer-target="dock"]', 'data-state', 'open');
            $problems = [...$problems, ...$this->check('/p/…/forum/t/… Editor ('.$scheme->value.')')];
        }
        // closed groups: list, form and group page with invitation links
        $group = static::getContainer()->get(CommunityGroups::class)->create(
            static::getContainer()->get(CommunityContext::class)->viewerFor($settings, $user, $member),
            'Klasse 5b', 'Eltern der 5b', CommunityGroupVisibility::Listed, true,
        );
        foreach (['forum/gruppen', 'forum/gruppen/neu', 'forum/gruppen/'.$group->getId()] as $path) {
            $this->client->request('GET', '/p/'.$settings->getSlug().'/'.$path);
            $this->client->waitFor('main');
            $problems = [...$problems, ...$this->check('/p/…/'.$path)];
        }
        // search with hits and filters, the shortcut overview and the menu of the bell
        $this->client->request('GET', '/p/'.$settings->getSlug().'/forum/suche?q=Grundschule');
        $this->client->waitFor('main');
        $problems = [...$problems, ...$this->check('/p/…/forum/suche')];
        $this->client->executeScript('document.querySelector(\'[data-action~="community-keys#open"]\').click()');
        $this->client->waitForVisibility('#community-keys');
        $problems = [...$problems, ...$this->check('/p/…/forum Tastenkürzel')];
        $this->client->request('GET', '/p/'.$settings->getSlug().'/forum');
        $this->client->waitFor('main');
        $this->client->executeScript('document.querySelector(\'#community-bell\').closest(\'details\').open = true');
        $this->client->waitFor('#community-bell h2');
        $problems = [...$problems, ...$this->check('/p/…/forum Glocke')];
        foreach (['light', 'dark'] as $theme) {
            foreach (self::PAGES as $path) {
                $this->client->request('GET', $path);
                $this->client->waitFor('main');
                $this->client->executeScript(\sprintf('document.documentElement.dataset.theme = %s', json_encode($theme)));
                $problems = [...$problems, ...$this->check($path.' ('.$theme.')')];
            }
        }

        self::assertSame([], $problems, "axe findings:\n".implode("\n", $problems));
    }

    /**
     * @return list<string>
     */
    private function check(string $label): array
    {
        // no colour transitions while measuring contrast
        $this->client->executeScript("const s = document.createElement('style'); s.textContent = '*, *::before, *::after { transition: none !important; animation: none !important; }'; document.head.append(s);");
        $this->client->executeScript((string) file_get_contents($this->axe()));
        /** @var list<array{id: string, impact: ?string, help: string, nodes: list<array{target: list<string>, message: string}>}> $violations */
        $violations = $this->client->executeAsyncScript(<<<'JS'
            const done = arguments[arguments.length - 1];
            axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']}})
                .then(r => done(r.violations.map(v => ({id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.slice(0, 5).map(n => ({target: n.target.map(String), message: (n.any[0] || n.all[0] || n.none[0] || {}).message || ''}))}))))
                .catch(e => done([{id: 'axe-error', impact: 'critical', help: String(e), nodes: []}]));
            JS);

        $problems = [];
        foreach ($violations as $v) {
            if (\in_array($v['impact'], ['serious', 'critical'], true)) {
                $targets = implode('
    ', array_map(static fn (array $n): string => implode(' ', $n['target']).('' !== $n['message'] ? ' ('.$n['message'].')' : ''), $v['nodes']));
                $problems[] = \sprintf('%s: [%s] %s – %s', $label, $v['id'], $v['help'], $targets);
            }
        }

        return $problems;
    }

    private function axe(): string
    {
        $file = \dirname(__DIR__, 2).'/var/axe-'.self::AXE_VERSION.'.min.js';
        if (!is_file($file)) {
            $script = file_get_contents('https://cdn.jsdelivr.net/npm/axe-core@'.self::AXE_VERSION.'/axe.min.js');
            if (false === $script) {
                self::markTestSkipped('axe-core could not be downloaded.');
            }
            file_put_contents($file, $script);
        }

        return $file;
    }
}
