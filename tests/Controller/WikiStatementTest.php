<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Comment;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\Poll;
use App\Entity\User;
use App\Entity\WikiPage;
use App\Enum\OrganizationRole;
use App\Tests\AppTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Statements in the handbook: comments per paragraph, put to a circular vote, locked while voting.
 */
final class WikiStatementTest extends AppTestCase
{
    private User $admin;
    private User $member;
    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createUser('owner@example.org', 'Eva Owner');
        $this->member = $this->createUser('member@example.org', 'Max Mitglied');
        $this->org = $this->createOrganization($this->admin);
        $this->org->addMember($this->member, OrganizationRole::Member);
        $this->em()->flush();
    }

    private function statement(string $body): WikiPage
    {
        $page = new WikiPage($this->org)->setTitle('Kita-Gebühren')->setBody($body)->setStatement(true);
        $this->em()->persist($page);
        $this->em()->persist($page->record($this->admin));
        $this->em()->flush();

        return $page;
    }

    private function token(WikiPage $page, string $action): string
    {
        $crawler = $this->client->request('GET', '/knowledge/'.$page->getId());

        return (string) $crawler->filter('form[action$="/'.$action.'"] input[name="_token"]')->attr('value');
    }

    public function testParagraphsKeepFencedCodeTogether(): void
    {
        $page = new WikiPage($this->org)->setBody("Erster Absatz\nzweite Zeile\n\n\n```\na\n\nb\n```\n\nDritter");
        self::assertSame(["Erster Absatz\nzweite Zeile", "```\na\n\nb\n```", 'Dritter'], $page->getParagraphs());
    }

    public function testNewStatementViaForm(): void
    {
        $this->login($this->admin);
        $crawler = $this->client->request('GET', '/knowledge/new?statement=1');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Speichern')->form();
        $checkbox = $form['wiki_page_form[statement]'];
        self::assertInstanceOf(ChoiceFormField::class, $checkbox);
        self::assertTrue($checkbox->hasValue());
        $form['wiki_page_form[title]'] = 'Stellungnahme Schulweg';
        $form['wiki_page_form[body]'] = "Wir fordern sichere Wege.\n\nDie Stadt soll handeln.";
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#statement-status', 'Entwurf');
        self::assertSelectorExists('#p-1');
    }

    public function testCommentsFollowTheirParagraphAndNotify(): void
    {
        $page = $this->statement("Die Gebühren steigen zu stark.\n\nWir schlagen eine Staffelung vor.");
        $this->login($this->member);
        $token = $this->token($page, 'comment');
        $this->client->request('POST', '/knowledge/'.$page->getId().'/comment', ['_token' => $token, 'paragraph' => '1', 'body' => 'Welche Stufen genau?']);
        self::assertResponseRedirects('/knowledge/'.$page->getId().'#p-1');
        $this->client->request('POST', '/knowledge/'.$page->getId().'/comment', ['_token' => $token, 'paragraph' => '', 'body' => 'Insgesamt gut.']);

        $this->client->request('GET', '/knowledge/'.$page->getId());
        self::assertSelectorTextContains('#p-1', 'Welche Stufen genau?');
        self::assertSelectorTextNotContains('#p-0', 'Welche Stufen genau?');
        self::assertSelectorTextContains('#comments', 'Insgesamt gut.');
        self::assertNotNull($this->em()->getRepository(Notification::class)->findOneBy(['recipient' => $this->admin]));

        // a paragraph inserted above: the comment moves along with its paragraph
        $this->em()->clear();
        $page = $this->em()->find(WikiPage::class, $page->getId());
        self::assertNotNull($page);
        $page->setBody("Vorweg ein neuer Absatz.\n\nDie Gebühren steigen zu stark.\n\nWir schlagen eine Staffelung vor, und zwar sozial.");
        $this->em()->flush();
        $this->client->request('GET', '/knowledge/'.$page->getId());
        self::assertSelectorTextContains('#p-2', 'Welche Stufen genau?');

        // paragraph removed: the comment stays, shown with its quote
        $page = $this->em()->find(WikiPage::class, $page->getId());
        self::assertNotNull($page);
        $page->setBody('Ganz neuer Text.');
        $this->em()->flush();
        $this->client->request('GET', '/knowledge/'.$page->getId());
        self::assertSelectorTextContains('#comments', 'Welche Stufen genau?');
        self::assertSelectorTextContains('#comments', 'Wir schlagen eine Staffelung vor');
    }

    public function testVoteLocksTheTextAndRecordsTheResolution(): void
    {
        $page = $this->statement("Wir lehnen die Erhöhung ab.\n\nBegründung folgt.");
        $this->login($this->admin);
        $token = $this->token($page, 'vote');
        $this->client->request('POST', '/knowledge/'.$page->getId().'/vote', ['_token' => $token, 'deadline' => '2000-01-01']);
        self::assertResponseRedirects('/knowledge/'.$page->getId());
        $this->client->request('POST', '/knowledge/'.$page->getId().'/vote', ['_token' => $token, 'deadline' => new \DateTimeImmutable('+3 days')->format('Y-m-d')]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Stellungnahme: Kita-Gebühren');

        $this->em()->clear();
        $page = $this->em()->find(WikiPage::class, $page->getId());
        self::assertNotNull($page);
        $poll = $page->getStatementPoll();
        self::assertInstanceOf(Poll::class, $poll);
        self::assertTrue($poll->isCircular());
        self::assertSame("Wir lehnen die Erhöhung ab.\n\nBegründung folgt.", $poll->getDescription());
        self::assertSame('voting', $page->getStatementStatus());

        // locked while voting
        $this->client->request('GET', '/knowledge/'.$page->getId().'/edit');
        self::assertResponseRedirects('/knowledge/'.$page->getId());
        $this->client->request('GET', '/knowledge/'.$page->getId());
        self::assertSelectorNotExists('form[action$="/vote"]');
        self::assertSelectorTextContains('#statement-status', 'Abstimmung läuft');

        // everybody votes yes, the admin closes: adopted with the text
        [$yes] = $poll->getOptions();
        foreach ([$this->member, $this->admin] as $voter) {
            $this->login($voter);
            $crawler = $this->client->request('GET', '/polls/'.$poll->getId());
            $this->client->request('POST', '/polls/'.$poll->getId().'/vote', [
                '_token' => $crawler->filter('form[action$="/vote"] input[name="_token"]')->attr('value'),
                'choice' => [(string) $yes->getId()],
            ]);
        }
        $crawler = $this->client->request('GET', '/polls/'.$poll->getId());
        self::assertSelectorTextContains('main', 'Stellungnahme „Kita-Gebühren“');
        $this->client->request('POST', '/polls/'.$poll->getId().'/close', ['_token' => $crawler->filter('form[action$="/close"] input[name="_token"]')->attr('value')]);

        $this->client->request('GET', '/knowledge/'.$page->getId());
        self::assertSelectorTextContains('#statement-status', 'Beschlossen');
        $this->em()->clear();
        $page = $this->em()->find(WikiPage::class, $page->getId());
        self::assertSame('Wir lehnen die Erhöhung ab.', explode("\n", (string) $page?->getStatementPoll()?->getResolution()?->getText())[0]);
    }

    public function testCommentsOnlyOnStatementsAndOwnDeletion(): void
    {
        $page = new WikiPage($this->org)->setTitle('Ablauf')->setBody('Text');
        $this->em()->persist($page);
        $statement = $this->statement('Text');
        $comment = Comment::onWikiPage($statement, $this->admin, 0)->setBody('Von Eva');
        $this->em()->persist($comment);
        $this->em()->flush();

        $this->login($this->member);
        $token = $this->token($statement, 'comment');
        $this->client->request('POST', '/knowledge/'.$page->getId().'/comment', ['_token' => $token, 'body' => 'Nicht hier']);
        self::assertSame(1, $this->em()->getRepository(Comment::class)->count([]));
        $this->client->request('POST', '/knowledge/'.$statement->getId().'/comment/'.$comment->getId().'/delete', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);
    }
}
