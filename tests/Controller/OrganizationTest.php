<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Invitation;
use App\Entity\JoinRequest;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\User;
use App\Enum\Feature;
use App\Enum\NotificationType;
use App\Enum\OrganizationRole;
use App\Repository\UserRepository;
use App\Service\InvitationManager;
use App\Tests\AppTestCase;

final class OrganizationTest extends AppTestCase
{
    public function testAdministrationIsSplitIntoTabs(): void
    {
        $owner = $this->login();
        $org = $this->createOrganization($owner);
        $member = $this->createUser('member@example.org', 'Mia Member');
        $org->addMember($member, OrganizationRole::Member);
        $this->em()->persist(new JoinRequest($org, $this->createUser('fremd@example.org', 'Sven Fremd')));
        $this->em()->flush();

        $this->client->request('GET', '/organizations/'.$org->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#org-tab-overview[aria-current="page"]');
        self::assertSelectorTextContains('#org-tab-members .badge', '1');
        self::assertSelectorExists('a[href="/organizations/'.$org->getId().'/members#invite-heading"]');
        self::assertSelectorNotExists('#members-heading');

        $this->client->request('GET', '/organizations/'.$org->getId().'/members');
        self::assertSelectorExists('#org-tab-members[aria-current="page"]');
        self::assertSelectorTextContains('#members-heading', 'Mitglieder');
        // same count in heading and list: full members, guests separately
        $guest = $this->createUser('gast@example.org', 'Gina Gast');
        $this->em()->find(Organization::class, $org->getId())?->addMember($guest, OrganizationRole::Guest);
        $this->em()->flush();
        $this->client->request('GET', '/organizations/'.$org->getId().'/members');
        self::assertSelectorTextContains('#members-heading', '2 Mitglieder · 1 Gast');
        self::assertSelectorTextContains('#join-requests', 'Sven Fremd');
        // deleting sits in the "…" menu, not as a bare icon
        self::assertSelectorExists('#organization-more form[action="/organizations/'.$org->getId().'/delete"]');
        self::assertSelectorNotExists('#accounts-heading');

        $this->client->request('GET', '/organizations/'.$org->getId().'/mailbox');
        self::assertSelectorExists('#accounts-heading');
        self::assertSelectorExists('#snippets-heading');
        self::assertSelectorNotExists('#members-heading');

        // without the mail area there is no mailbox tab
        $org = $this->em()->find(Organization::class, $org->getId());
        self::assertNotNull($org);
        $org->setEnabledFeatures(array_filter(Feature::cases(), static fn (Feature $f): bool => Feature::Mail !== $f));
        $this->em()->flush();
        $this->client->request('GET', '/organizations/'.$org->getId());
        self::assertSelectorNotExists('#org-tab-mailbox');
        $this->client->request('GET', '/organizations/'.$org->getId().'/mailbox');
        self::assertResponseRedirects('/organizations/'.$org->getId());

        // members see the tabs, but neither the public page nor the settings
        $this->login($member);
        $this->client->request('GET', '/organizations/'.$org->getId());
        self::assertSelectorExists('#org-tab-members');
        self::assertSelectorNotExists('#org-tab-settings');
        self::assertSelectorNotExists('#org-tab-public');
    }

    public function testCreateOrganizationMakesCreatorAdmin(): void
    {
        $user = $this->login();
        $this->client->request('GET', '/organizations/new');
        $this->client->submitForm('Speichern', [
            'organization_form[name]' => 'SEV Musterstadt',
            'organization_form[color]' => '#16a34a',
        ]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('#detail-heading', 'SEV Musterstadt');

        $org = $this->em()->getRepository(Organization::class)->findOneBy(['name' => 'SEV Musterstadt']);
        self::assertNotNull($org);
        self::assertTrue($org->isAdmin($this->em()->find(User::class, $user->getId()) ?? $user));
    }

    public function testNonMembersCannotSeeOrganization(): void
    {
        $org = $this->createOrganization($this->createUser('owner@example.org', 'Owner'));
        $this->login();
        $this->client->request('GET', '/organizations/'.$org->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testMembersCannotEdit(): void
    {
        $member = $this->createUser();
        $org = $this->createOrganization($this->createUser('owner@example.org', 'Owner'));
        $org->addMember($member, OrganizationRole::Member);
        $this->em()->flush();
        $this->login($member);

        $this->client->request('GET', '/organizations/'.$org->getId());
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/organizations/'.$org->getId().'/edit');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLastAdminCannotLeave(): void
    {
        $owner = $this->login();
        $org = $this->createOrganization($owner);
        $membership = $org->getMembership($owner);
        self::assertNotNull($membership);

        $crawler = $this->client->request('GET', '/organizations/'.$org->getId().'/members');
        $form = $crawler->filter(\sprintf('form[action$="/members/%d/remove"]', $membership->getId()))->form();
        $this->client->submit($form);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role=status]', 'mindestens einen Administrator');
    }

    public function testBulkMemberChangesCanBeUndone(): void
    {
        $owner = $this->login();
        $org = $this->createOrganization($owner);
        $kim = $this->createUser('kim@example.org', 'Kim Member');
        $nora = $this->createUser('nora@example.org', 'Nora Neu');
        $org->addMember($kim, OrganizationRole::Member);
        $org->addMember($nora, OrganizationRole::Member);
        $this->em()->flush();
        $ids = array_map(static fn (?\App\Entity\Membership $m): string => (string) $m?->getId(), [$org->getMembership($owner), $org->getMembership($kim), $org->getMembership($nora)]);

        $crawler = $this->client->request('GET', '/organizations/'.$org->getId().'/members');
        $form = $crawler->filter('#members-bulk-form')->form();
        $token = (string) $crawler->filter('#members-bulk-form input[name="_token"]')->attr('value');
        $this->client->request('POST', $form->getUri(), ['_token' => $token, 'action' => 'end_term', 'ids' => $ids]);
        $crawler = $this->client->followRedirect();
        // the admin (oneself) is left out
        self::assertSelectorTextContains('[role=status]', 'Amtszeit von 2 Mitgliedern beendet.');
        self::assertSelectorTextContains('#members-heading', '1 Mitglied · 2 ehemalig');

        $this->client->submit($crawler->filter('[role=status] form')->selectButton('Rückgängig')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('#members-heading', '3 Mitglieder');
        self::assertSelectorTextNotContains('#members-heading', 'ehemalig');
    }

    public function testInvitationForNewUserRegistersAndJoins(): void
    {
        $owner = $this->login();
        $org = $this->createOrganization($owner);
        $this->client->request('GET', '/organizations/'.$org->getId().'/members');
        $this->client->submitForm('Einladung anlegen', [
            'invitation_form[email]' => 'neu@example.org',
            'invitation_form[role]' => 'member',
        ]);
        // Rokoso sends no invitation email itself: the admin passes the link on
        self::assertEmailCount(0);
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('#detail-heading', 'Einladung verschicken');
        self::assertSelectorTextContains('main', 'kein E-Mail-Postfach');
        $text = $crawler->filter('#invitation-text')->text();
        self::assertStringContainsString('neu@example.org', $text);
        self::assertMatchesRegularExpression('~https?://\S+/invitation/\S+~', $text);
        $link = (string) preg_replace('~^.*?https?://[^/\s]+(/invitation/\S+).*$~s', '$1', $text);

        $this->client->request('GET', '/logout');
        $this->client->request('GET', $link);
        self::assertSelectorTextContains('main', 'Organisation');
        $this->client->clickLink('Neues Konto anlegen');
        $this->client->submitForm('Konto anlegen', [
            'registration_form[name]' => 'Neue Person',
            'registration_form[email]' => 'neu@example.org',
            'registration_form[plainPassword][first]' => 'ein-langes-passwort',
            'registration_form[plainPassword][second]' => 'ein-langes-passwort',
        ]);
        self::assertResponseRedirects('/login');

        $this->em()->clear();
        $newUser = static::getContainer()->get(UserRepository::class)->findOneByEmail('neu@example.org');
        self::assertNotNull($newUser);
        self::assertTrue($newUser->isVerified());
        $org = $this->em()->find(Organization::class, $org->getId());
        self::assertNotNull($org?->getMembership($newUser));
    }

    public function testExistingUserAcceptsInvitation(): void
    {
        $owner = $this->createUser('owner@example.org', 'Owner');
        $org = $this->createOrganization($owner);
        $invitation = new Invitation($org, 'anna@example.org', OrganizationRole::Admin, $owner);
        $this->em()->persist($invitation);
        $this->em()->flush();

        $user = $this->login();
        $this->client->request('GET', '/invitation/'.$invitation->getToken());
        $this->client->submitForm('Einladung annehmen');
        self::assertResponseRedirects('/organizations/'.$org->getId());

        $this->em()->clear();
        $org = $this->em()->find(Organization::class, $org->getId());
        self::assertTrue($org?->isAdmin($this->em()->find(User::class, $user->getId()) ?? $user));
    }

    public function testInvitingAnExistingAccountNotifiesItUntilRevoked(): void
    {
        $anna = $this->createUser();
        $owner = $this->login($this->createUser('owner@example.org', 'Owner'));
        $org = $this->createOrganization($owner);
        $this->client->request('GET', '/organizations/'.$org->getId().'/members');
        $this->client->submitForm('Einladung anlegen', [
            'invitation_form[email]' => 'Anna@Example.org',
            'invitation_form[role]' => 'member',
        ]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'unter ihren Benachrichtigungen');
        self::assertSelectorTextContains('#invitation-text', 'schon ein Konto');
        $crawler = $this->client->request('GET', '/organizations/'.$org->getId().'/members');

        $notifications = fn (): array => $this->em()->getRepository(Notification::class)->findBy(['recipient' => $anna->getId()]);
        self::assertCount(1, $notifications());
        self::assertSame(NotificationType::Invitation, $notifications()[0]->getType());
        self::assertStringStartsWith('/invitation/', $notifications()[0]->getUrl());

        $this->client->submit($crawler->filter('form[action$="/revoke"]')->form());
        $this->em()->clear();
        self::assertCount(0, $notifications());
    }

    public function testInvitationOnlyWorksForTheInvitedAddress(): void
    {
        $owner = $this->createUser('owner@example.org', 'Owner');
        $org = $this->createOrganization($owner);
        $invitation = new Invitation($org, 'anna@example.org', OrganizationRole::Member, $owner);
        $this->em()->persist($invitation);
        $this->em()->flush();

        // logged out: the address has an account, so log in instead of registering
        $this->createUser();
        $this->client->request('GET', '/invitation/'.$invitation->getToken());
        self::assertSelectorTextContains('main', 'gilt für anna@example.org');
        self::assertSelectorExists('a:contains("Anmelden und annehmen")');

        $other = $this->login($this->createUser('other@example.org', 'Other'));
        $this->client->request('GET', '/invitation/'.$invitation->getToken());
        self::assertSelectorTextContains('main', 'Du bist als other@example.org angemeldet');
        self::assertSelectorNotExists('form[action$="/accept"]');

        $this->expectException(\LogicException::class);
        static::getContainer()->get(InvitationManager::class)->join($invitation, $other);
    }

    public function testInvitationIsSentFromTheOrganizationMailbox(): void
    {
        $owner = $this->login($this->createUser('owner@example.org', 'Owner'));
        $org = $this->createOrganization($owner);
        $account = $this->createMailAccount($org);
        $other = $this->createOrganization($owner, 'Andere');
        $invitation = static::getContainer()->get(InvitationManager::class)->invite($org, 'neu@example.org', OrganizationRole::Member, $owner);
        self::assertEmailCount(0);

        $crawler = $this->client->request('GET', '/organizations/'.$org->getId().'/members');
        $this->client->click($crawler->filter('a:contains("Verschicken")')->link());
        self::assertSelectorTextContains('main', 'sev@example.org');

        $crawler = $this->client->clickLink('E-Mail schreiben');
        self::assertResponseIsSuccessful();
        self::assertSame((string) $account->getId(), $crawler->filter('#compose_form_account option[selected]')->attr('value'));
        self::assertSame('neu@example.org', $crawler->filter('#compose_form_to')->attr('value'));
        self::assertStringContainsString('Einladung zu', (string) $crawler->filter('#compose_form_subject')->attr('value'));
        self::assertStringContainsString('/invitation/'.$invitation->getToken(), $crawler->filter('#compose_form_body')->text());
        // nothing is sent until the admin sends the email
        self::assertEmailCount(0);

        // other organizations' invitations are not reachable
        $this->client->request('GET', \sprintf('/organizations/%d/invitations/%d', $other->getId(), $invitation->getId()));
        self::assertResponseStatusCodeSame(404);
    }
}
