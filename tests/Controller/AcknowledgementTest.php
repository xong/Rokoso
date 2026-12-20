<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Acknowledgement;
use App\Entity\CommunityTopic;
use App\Entity\ForumBoard;
use App\Entity\ForumPost;
use App\Entity\ForumTopic;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\PublicSettings;
use App\Entity\User;
use App\Enum\NotificationType;
use App\Enum\OrganizationRole;
use App\Tests\AppTestCase;
use Psr\Cache\CacheItemPoolInterface;

/**
 * "Zur Kenntnis nehmen": the author asks the members, members confirm, the author sees who is missing.
 */
final class AcknowledgementTest extends AppTestCase
{
    private User $admin;
    private User $member;
    private Organization $org;
    private ForumTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(CacheItemPoolInterface::class)->clear();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->member = $this->createUser('bert@example.org', 'Bert Beispiel');
        $this->org = $this->createOrganization($this->admin);
        $this->org->addMember($this->member, OrganizationRole::Member);
        $board = new ForumBoard($this->org, $this->admin)->setName('Vorstand');
        $this->topic = new ForumTopic($board, $this->admin)->setTitle('Neue Geschäftsordnung');
        $this->topic->addPost(new ForumPost($this->topic, $this->admin)->setBody('Gilt ab Januar.'));
        $this->em()->persist($board);
        $this->em()->persist($this->topic);
        $this->em()->persist((new PublicSettings($this->org))->setSlug('sev-test')->setInfoEnabled(true));
        $this->em()->flush();
    }

    public function testMembersConfirmAndTheAuthorSeesWhoIsMissing(): void
    {
        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/forum/topic/'.$this->topic->getId());
        $this->client->submit($crawler->selectButton('Alle Mitglieder um Kenntnisnahme bitten')->form());
        self::assertResponseRedirects('/forum/topic/'.$this->topic->getId().'#acknowledge');
        self::assertSame(1, $this->em()->getRepository(Notification::class)->count(['type' => NotificationType::Acknowledge]));

        $crawler = $this->client->request('GET', '/forum/topic/'.$this->topic->getId());
        self::assertSelectorTextContains('#acknowledge', '0 von 2 haben bestätigt');
        self::assertSelectorTextContains('#acknowledge', 'Bert Beispiel');

        // the member sees it on "Heute" and confirms
        $this->login($this->member);
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('#acknowledge-today-heading', 'Bitte zur Kenntnis nehmen');
        self::assertSelectorTextContains('main', 'Neue Geschäftsordnung');
        $crawler = $this->client->request('GET', '/forum/topic/'.$this->topic->getId());
        self::assertStringNotContainsString('erinnern', $crawler->filter('#acknowledge')->text());
        $token = (string) $crawler->filter('#acknowledge input[name="_token"]')->attr('value');
        $this->client->submit($crawler->selectButton('Gelesen und zur Kenntnis genommen')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('#acknowledge', 'Du hast am');
        self::assertSelectorTextContains('#acknowledge', '1 von 2 haben bestätigt');
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('#acknowledge-today-heading');

        // only the author or managers can stop or remind
        $this->client->request('POST', '/forum/topic/'.$this->topic->getId().'/acknowledge/stop', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);

        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/forum/topic/'.$this->topic->getId());
        $this->client->submit($crawler->selectButton('Eine Person erinnern')->form());
        self::assertResponseRedirects();
        $crawler = $this->client->request('GET', '/forum/topic/'.$this->topic->getId());
        $this->client->submit($crawler->selectButton('Gelesen und zur Kenntnis genommen')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('#acknowledge', 'Alle haben bestätigt');
    }

    public function testRequestAndConfirmationsMoveIntoTheMergedForum(): void
    {
        $this->topic->setAcknowledgeRequired(true);
        $this->em()->persist(new Acknowledgement($this->member, $this->topic));
        $this->em()->flush();

        $this->login($this->admin);
        $this->client->request('GET', '/forum/merge/'.$this->org->getId());
        $this->client->submitForm('Jetzt übernehmen');
        $this->em()->clear();
        $topic = $this->em()->getRepository(CommunityTopic::class)->findOneBy(['legacyTopicId' => $this->topic->getId()]);
        self::assertNotNull($topic);
        self::assertTrue($topic->isAcknowledgeRequired());

        $crawler = $this->client->request('GET', '/p/sev-test/forum/t/'.$topic->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#acknowledge', '1 von 2 haben bestätigt');
        $this->client->submit($crawler->selectButton('Gelesen und zur Kenntnis genommen')->form());
        self::assertResponseRedirects('/p/sev-test/forum/t/'.$topic->getId().'#acknowledge');
        self::assertSame(2, $this->em()->getRepository(Acknowledgement::class)->count(['communityTopic' => $topic->getId()]));
    }
}
