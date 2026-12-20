<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Contact;
use App\Entity\Facility;
use App\Entity\FacilityReport;
use App\Entity\Folder;
use App\Entity\Invitation;
use App\Entity\JoinRequest;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\PublicSettings;
use App\Enum\FacilityRole;
use App\Enum\Feature;
use App\Enum\NotificationType;
use App\Enum\OrganizationRole;
use App\Participation\PublicGuard;
use App\Repository\FacilityReportRepository;
use App\Repository\FacilityRepository;
use App\Service\RetentionCleaner;
use App\Tests\AppTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Change of term: join link, inviting many at once, election results reported by facilities, the checklist.
 */
final class TermChangeTest extends AppTestCase
{
    public function testJoinLinkLetsInvitedPeopleInAndOthersAsk(): void
    {
        $admin = $this->createUser('owner@example.org', 'Eva Owner');
        $org = $this->createOrganization($admin);
        $invited = $this->createUser('ina@example.org', 'Ina Eingeladen');
        $stranger = $this->createUser('sven@example.org', 'Sven Fremd');
        $this->em()->persist(new Invitation($org, 'ina@example.org', OrganizationRole::Member, $admin));
        $this->em()->flush();

        $this->login($admin);
        $this->client->request('GET', '/organizations/'.$org->getId().'/members');
        $this->client->submitForm('Beitrittslink einschalten');
        self::assertResponseRedirects();
        $token = $this->reload($org)->getJoinToken();
        self::assertNotNull($token);

        // invited address: joins right away
        $this->login($invited);
        $this->client->request('GET', '/join/'.$token);
        self::assertSelectorTextContains('main', 'Für ina@example.org liegt eine Einladung vor');
        $this->client->submitForm('Einladung annehmen');
        self::assertNotNull($this->reload($org)->getMembership($this->reload($invited)));

        // anybody else asks, the admins decide
        $this->login($stranger);
        $this->client->request('GET', '/join/'.$token);
        $this->client->submitForm('Beitritt anfragen', ['note' => 'Kita Sonnenschein']);
        self::assertResponseRedirects('/join/'.$token);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Deine Anfrage liegt der Verwaltung vor');
        self::assertNull($this->reload($org)->getMembership($this->reload($stranger)));
        self::assertSame(1, $this->em()->getRepository(Notification::class)->count(['type' => NotificationType::JoinRequest]));

        $this->login($admin);
        $this->client->request('GET', '/organizations/'.$org->getId().'/members');
        self::assertSelectorTextContains('#join-requests', 'Sven Fremd');
        self::assertSelectorTextContains('#join-requests', 'Kita Sonnenschein');
        $this->client->submitForm('Aufnehmen');
        self::assertNotNull($this->reload($org)->getMembership($this->reload($stranger)));
        self::assertSame(0, $this->em()->getRepository(JoinRequest::class)->count([]));

        // switched off: the link no longer works
        $this->client->request('GET', '/organizations/'.$org->getId().'/members');
        $this->client->submitForm('Ausschalten');
        self::assertNull($this->reload($org)->getJoinToken());
        $this->client->request('GET', '/join/'.$token);
        self::assertSelectorTextContains('main', 'Dieser Beitrittslink gilt nicht mehr');
    }

    public function testInviteManyFromAddressesAndFacilities(): void
    {
        $admin = $this->login();
        $org = $this->createOrganization($admin);
        $this->createMailAccount($org);
        $this->facility($org, 'Kita Sonnenschein', 'miriam@example.org');
        $member = $this->createUser('bert@example.org', 'Bert Mitglied');
        $org->addMember($member, OrganizationRole::Member);
        $this->em()->flush();

        $crawler = $this->client->request('GET', '/organizations/'.$org->getId().'/invite-many');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Einladungen anlegen')->form();
        $form['addresses'] = "Carla <carla@example.org>, bert@example.org\nDora@Example.org";
        $facilities = $form['facilities'];
        \assert($facilities instanceof ChoiceFormField);
        $facilities->tick();
        $crawler = $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', '3 Einladungen angelegt');
        self::assertSelectorTextContains('main', 'Schon Mitglied: bert@example.org');
        $emails = array_map(static fn (Invitation $i): string => $i->getEmail(), $this->em()->getRepository(Invitation::class)->findAll());
        sort($emails);
        self::assertSame(['carla@example.org', 'dora@example.org', 'miriam@example.org'], $emails);

        // the circular goes out from the mailbox, one mail per address, with the join link
        $token = $this->reload($org)->getJoinToken();
        self::assertNotNull($token);
        $compose = $crawler->selectLink('Rundmail vorbereiten')->attr('href');
        self::assertNotNull($compose);
        $this->client->request('GET', $compose);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="compose_form[circular]"][checked]');
        self::assertStringContainsString('/join/'.$token, (string) $this->client->getCrawler()->filter('textarea[name="compose_form[body]"]')->text());
    }

    public function testFacilitiesReportTheirElectionResult(): void
    {
        $admin = $this->createUser('owner@example.org', 'Eva Owner');
        $org = $this->createOrganization($admin);
        $this->createMailAccount($org);
        $facility = $this->facility($org, 'Kita Sonnenschein', 'alt@example.org', new \DateTimeImmutable('-2 years'));
        $old = $facility->getRepresentative();
        self::assertNotNull($old);
        $this->em()->persist((new PublicSettings($org))->setSlug('sev-test')->setReportEnabled(true));
        $this->em()->flush();
        self::assertSame([$facility->getId()], array_map(static fn (Facility $f): ?int => $f->getId(),
            self::getContainer()->get(FacilityRepository::class)->search($admin, '', FacilityRepository::NOT_REPORTED)));

        $crawler = $this->client->request('GET', '/p/sev-test');
        self::assertSelectorExists('section#report a[href="/p/sev-test/wahlergebnis"]');
        $crawler = $this->client->request('GET', '/p/sev-test/wahlergebnis');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Wahlergebnis senden')->form();
        $data = array_replace_recursive($form->getPhpValues(), ['report' => [
            'facility' => (string) $facility->getId(), 'electedOn' => (new \DateTimeImmutable('-3 days'))->format('Y-m-d'),
            'repFirstName' => 'Nora', 'repLastName' => 'Neu', 'repEmail' => 'Nora@example.org',
            'depFirstName' => 'Paul', 'depLastName' => 'Stell', 'depEmail' => 'paul@example.org',
            'reporterName' => 'Leitung Sonnenschein', 'reporterEmail' => 'leitung@example.org', 'consent' => '1',
        ]]);
        $data['report'][PublicGuard::STAMP] = self::getContainer()->get(PublicGuard::class)->stamp(time() - 30);
        $this->client->request('POST', $form->getUri(), $data);
        self::assertSelectorTextContains('main', 'Die Meldung ist angekommen');
        self::assertSame(1, $this->em()->getRepository(Notification::class)->count(['type' => NotificationType::FacilityReport]));

        // the admin takes it over onto the seats, dated with the election
        $this->login($admin);
        $this->client->request('GET', '/contacts/facilities');
        self::assertSelectorTextContains('main', '1 neue Wahlmeldung übernehmen');
        $this->client->request('GET', '/contacts/facilities/reports');
        self::assertSelectorTextContains('main', 'Nora Neu');
        self::assertSelectorTextContains('main', 'ersetzt Alt Vertretung');
        $this->client->submitForm('Übernehmen', ['remove_previous' => '1']);
        self::assertResponseRedirects('/contacts/facilities/reports');

        $this->em()->clear();
        $facility = $this->em()->find(Facility::class, $facility->getId());
        self::assertNotNull($facility);
        self::assertSame('nora@example.org', $facility->getRepresentative()?->getEmail());
        self::assertSame('paul@example.org', $facility->getDeputy()?->getEmail());
        self::assertTrue($facility->isReportedThisTerm());
        self::assertNull($this->em()->find(Contact::class, $old->getId()), 'the replaced person held no other seat');
        $report = $this->em()->getRepository(FacilityReport::class)->findOneBy([]);
        self::assertNotNull($report);
        self::assertTrue($report->isAccepted());
        self::assertSame([], self::getContainer()->get(FacilityReportRepository::class)->findPending($facility->getOrganization()->getAdmins()[0]));

        // processed reports are deleted after a while
        $this->em()->getConnection()->executeStatement('UPDATE facility_report SET processed_at = ?', [(new \DateTimeImmutable('-31 days'))->format('Y-m-d H:i:s')]);
        self::assertSame(1, self::getContainer()->get(RetentionCleaner::class)->clean()['reports']);
    }

    public function testReminderCircularAndChecklist(): void
    {
        $admin = $this->login();
        $org = $this->createOrganization($admin);
        $this->createMailAccount($org);
        $this->facility($org, 'Kita Alt', 'alt@example.org', new \DateTimeImmutable('-2 years'));
        $this->facility($org, 'Kita Neu', 'neu@example.org', new \DateTimeImmutable('today'));
        $this->em()->persist((new PublicSettings($org))->setSlug('sev-test')->setReportEnabled(true));
        $this->em()->flush();

        // only the facility without a result this school year, with the link to the form
        $addresses = self::getContainer()->get(FacilityRepository::class)->addresses($org, FacilityRepository::TO_NOT_REPORTED);
        self::assertSame(['Kita Alt <kita-alt@example.org>'], $addresses);
        $crawler = $this->client->request('GET', '/contacts/facilities');
        $link = $crawler->filter('a[href*="recipients=not_reported"]')->attr('href');
        self::assertNotNull($link);
        $this->client->request('GET', $link);
        self::assertSelectorExists('input[name="compose_form[to]"][value*="kita-alt@example.org"]');
        self::assertStringContainsString('/p/sev-test/wahlergebnis', (string) $this->client->getCrawler()->filter('textarea[name="compose_form[body]"]')->text());

        $this->client->request('GET', '/organizations/'.$org->getId().'/term-change');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', '1 von 2 Einrichtungen haben seit dem');
        self::assertSelectorExists('main a[href="/organizations/'.$org->getId().'/invite-many"]');
    }

    public function testTemplatePresetsAreasAndFolders(): void
    {
        $this->login();
        $this->client->request('GET', '/organizations/new');
        $this->client->clickLink('Elternvertretung einer Kita oder Schule');
        self::assertSelectorExists('a[aria-current="true"][href="/organizations/new"]');
        self::assertSelectorExists('input[name="organization_form[enabledFeatures][]"][value="facilities"]:not([checked])');
        self::assertSelectorExists('input[name="organization_form[enabledFeatures][]"][value="meetings"][checked]');
        $this->client->submitForm('Speichern', ['organization_form[name]' => 'Elternrat Kita Sonnenschein']);
        self::assertResponseRedirects();

        $org = $this->em()->getRepository(Organization::class)->findOneBy(['name' => 'Elternrat Kita Sonnenschein']);
        self::assertNotNull($org);
        self::assertFalse($org->hasFeature(Feature::Facilities));
        self::assertTrue($org->hasFeature(Feature::Meetings));
        $folders = array_map(static fn (Folder $f): string => $f->getName(), $this->em()->getRepository(Folder::class)->findBy(['organization' => $org], ['name' => 'ASC']));
        self::assertSame(['Protokolle', 'Satzung und Geschäftsordnung', 'Vorlagen'], $folders);
    }

    private function facility(Organization $org, string $name, string $representative, ?\DateTimeImmutable $reportedOn = null): Facility
    {
        $owner = $org->getAdmins()[0];
        $contact = (new Contact($owner))->setFirstName('Alt')->setLastName('Vertretung')->setEmail($representative)->setOrganization($org);
        $slug = strtolower(str_replace(' ', '-', $name));
        $facility = (new Facility($org))->setName($name)->setEmail($slug.'@example.org')->setReportedOn($reportedOn);
        $facility->setPerson(FacilityRole::Representative, $contact);
        $this->em()->persist($contact);
        $this->em()->persist($facility);
        $this->em()->flush();

        return $facility;
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function reload(object $entity): object
    {
        $this->em()->clear();
        $id = $this->em()->getClassMetadata($entity::class)->getIdentifierValues($entity);
        $fresh = $this->em()->find($entity::class, $id);
        self::assertNotNull($fresh);

        return $fresh;
    }
}
