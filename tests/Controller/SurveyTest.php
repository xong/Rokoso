<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Survey;
use App\Tests\AppTestCase;

final class SurveyTest extends AppTestCase
{
    public function testNewSurveyLeadsToTheQuestions(): void
    {
        $this->createOrganization($this->login());
        $this->client->request('GET', '/surveys/new');
        self::assertSelectorTextContains('main form', 'im nächsten Schritt');

        $this->client->submitForm('Weiter zu den Fragen', ['survey_form[title]' => 'Schulweg']);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('#detail-heading', 'Schulweg');
        self::assertSelectorExists('button:contains("Frage hinzufügen")');
    }

    /** Showing a closed survey must not show (or make) it open again. */
    public function testClosedSurveyIsShownAsClosed(): void
    {
        $org = $this->createOrganization($user = $this->login());
        $survey = (new Survey($org, $user))->setTitle('Schulweg');
        $survey->start();
        $survey->close();
        $this->em()->persist($survey);
        $this->em()->flush();

        $this->client->request('GET', '/surveys/'.$survey->getId());
        self::assertSelectorTextContains('main', 'Beendet');
        self::assertSelectorNotExists('form[action$="/close"]');
        $this->em()->clear();
        self::assertTrue($this->em()->find(Survey::class, $survey->getId())?->isClosed());
    }
}
