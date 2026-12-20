<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Organization;
use App\Entity\User;
use App\Enum\OrganizationRole;
use App\Enum\TwoFactorPolicy;
use App\Tests\AppTestCase;

/**
 * Organizations require two-factor login for admins or all members.
 */
final class TwoFactorPolicyTest extends AppTestCase
{
    private const string SECRET = 'JBSWY3DPEHPK3PXP';

    private User $admin;
    private User $member;
    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->member = $this->createUser('bert@example.org', 'Bert Beispiel');
        $this->org = $this->createOrganization($this->admin);
        $this->org->addMember($this->member, OrganizationRole::Member);
        $this->em()->flush();
    }

    public function testAdminsCannotLockThemselvesOut(): void
    {
        $this->login($this->admin);
        $this->client->request('GET', '/organizations/'.$this->org->getId().'/edit');
        $this->client->submitForm('Speichern', ['organization_form[twoFactorPolicy]' => 'admins']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Richte zuerst selbst die Zwei-Faktor-Anmeldung ein');
        $this->em()->clear();
        self::assertSame(TwoFactorPolicy::Off, $this->em()->find(Organization::class, $this->org->getId())?->getTwoFactorPolicy());
    }

    public function testMembersWithoutTwoFactorAreLedToTheSetup(): void
    {
        $this->admin->setTotpSecret(self::SECRET);
        $this->em()->flush();
        $this->login($this->admin);
        $this->client->request('GET', '/organizations/'.$this->org->getId().'/edit');
        $this->client->submitForm('Speichern', ['organization_form[twoFactorPolicy]' => 'all']);
        self::assertResponseRedirects();
        $this->client->request('GET', '/organizations/'.$this->org->getId().'/members');
        self::assertSelectorTextContains('main', 'ohne Zwei-Faktor-Anmeldung');

        $this->login($this->member);
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/profile/security/2fa');
        $this->client->request('GET', '/tasks');
        self::assertResponseRedirects('/profile/security/2fa');
        $this->client->request('GET', '/profile/security/2fa');
        self::assertSelectorTextContains('main', 'Diese Organisation verlangt die Zwei-Faktor-Anmeldung: SEV Musterstadt');
        $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful();

        // with two-factor login all is open again – and it stays on
        $member = $this->em()->find(User::class, $this->member->getId());
        self::assertNotNull($member);
        $member->setTotpSecret(self::SECRET);
        $this->em()->flush();
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $crawler = $this->client->request('GET', '/profile/security');
        $this->client->submit($crawler->filter('form[action$="/2fa/disable"]')->form(), ['confirm_password[currentPassword]' => 'geheim-geheim']);
        self::assertResponseRedirects('/profile/security');
        $this->em()->clear();
        self::assertTrue($this->em()->find(User::class, $this->member->getId())?->isTotpAuthenticationEnabled());
    }

    public function testOnlyAdminsWhenRequiredForAdmins(): void
    {
        $this->org->setTwoFactorPolicy(TwoFactorPolicy::Admins);
        $this->em()->flush();

        $this->login($this->member);
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $this->login($this->admin);
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/profile/security/2fa');
    }
}
