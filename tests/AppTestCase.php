<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\MailAccount;
use App\Entity\Organization;
use App\Entity\User;
use App\Enum\OrganizationRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

abstract class AppTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        // Request::create() pretends an English browser; the pages for parents would follow it (LocaleListener)
        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de-DE,de;q=0.9']);
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function createUser(string $email = 'anna@example.org', string $name = 'Anna Schulz', bool $verified = true, string $password = 'geheim-geheim'): User
    {
        $user = (new User())->setEmail($email)->setName($name)->setVerified($verified);
        $hasher = static::getContainer()->get('security.user_password_hasher');
        $user->setPassword($hasher->hashPassword($user, $password));
        $this->em()->persist($user);
        $this->em()->flush();

        return $user;
    }

    /**
     * First link in the last sent mail matching the given path fragment.
     */
    protected function linkFromLastMail(string $pathPattern): string
    {
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#(?:https?://[^/\s"<]+)?'.$pathPattern.'[^\s"<]*#', (string) $email->getHtmlBody(), $m));

        return html_entity_decode($m[0]);
    }

    protected function createOrganization(User $admin, string $name = 'SEV Musterstadt'): Organization
    {
        $organization = (new Organization())->setName($name);
        $organization->addMember($admin, OrganizationRole::Admin);
        $this->em()->persist($organization);
        $this->em()->flush();

        return $organization;
    }

    protected function createMailAccount(Organization $organization, string $email = 'sev@example.org'): MailAccount
    {
        $account = (new MailAccount($organization))
            ->setName('Postfach')
            ->setEmailAddress($email)
            ->setSenderName('SEV Musterstadt')
            ->setImapHost('imap.example.org')
            ->setImapUsername($email)
            ->setSmtpHost('smtp.example.org');
        $this->em()->persist($account);
        $this->em()->flush();

        return $account;
    }

    protected function login(?User $user = null): User
    {
        $user ??= $this->createUser();
        $this->client->loginUser($user);

        return $user;
    }
}
