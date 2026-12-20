<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Contact;
use App\Entity\Folder;
use App\Entity\Meeting;
use App\Entity\Resolution;
use App\Entity\StoredFile;
use App\Entity\WikiPage;
use App\Enum\OrganizationRole;
use App\Service\FileStorage;
use App\Tests\AppTestCase;

/**
 * Archive of an organization as ZIP for admins.
 */
final class OrganizationArchiveTest extends AppTestCase
{
    public function testAdminsDownloadTheArchive(): void
    {
        $admin = $this->createUser('owner@example.org', 'Eva Owner');
        $member = $this->createUser('bert@example.org', 'Bert Beispiel');
        $org = $this->createOrganization($admin);
        $org->addMember($member, OrganizationRole::Member)->setPosition('Kassenwart');

        $this->em()->persist((new Resolution($org, $admin))->setNumber('2026/1')->setTitle('Haushalt 2027'));
        $this->em()->persist((new Meeting($org, $admin))->setTitle('Gesamtelternbeirat'));
        $parent = (new WikiPage($org))->setTitle('Abläufe')->setBody('Übersicht');
        $this->em()->persist($parent);
        $this->em()->persist((new WikiPage($org))->setTitle('Kasse prüfen')->setBody('Einmal im Jahr.')->setParent($parent));
        $folder = (new Folder($org, $admin))->setName('Allgemein');
        $sub = (new Folder($org, $admin, $folder))->setName('Protokolle');
        $this->em()->persist($folder);
        $this->em()->persist($sub);
        $storage = self::getContainer()->get(FileStorage::class);
        self::assertInstanceOf(FileStorage::class, $storage);
        $this->em()->persist(new StoredFile($sub, 'protokoll.txt', 'text/plain', 5, $storage->store('Hallo'), $admin));
        $this->em()->persist((new Contact($admin))->setOrganization($org)->setFirstName('Clara')->setLastName('Kontakt')->setEmail('clara@example.org'));
        $this->em()->flush();

        // members may not
        $this->login($member);
        $this->client->request('GET', '/organizations/'.$org->getId().'/archive');
        self::assertResponseStatusCodeSame(403);

        $this->login($admin);
        $this->client->request('GET', '/organizations/'.$org->getId());
        self::assertSelectorTextContains('#overview-archive', 'Archiv herunterladen');
        $this->client->request('GET', '/organizations/'.$org->getId().'/archive');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/zip');

        // the browser kit already sent the file (and the archive deleted it afterwards)
        $zipPath = (string) tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($zipPath, $this->client->getInternalResponse()->getContent());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zipPath));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        self::assertContains('index.html', $names);
        self::assertContains('handbuch/ablaeufe/kasse-pruefen.md', $names);
        self::assertContains('dateien/allgemein/protokolle/protokoll.txt', $names);
        self::assertContains('kontakte.vcf', $names);
        self::assertCount(1, preg_grep('#^sitzungen/.*gesamtelternbeirat.*\.html$#', $names) ?: []);
        self::assertStringContainsString('Haushalt 2027', (string) $zip->getFromName('beschluesse.csv'));
        self::assertStringContainsString('Kassenwart', (string) $zip->getFromName('mitglieder.csv'));
        self::assertStringContainsString('Clara', (string) $zip->getFromName('kontakte.vcf'));
        self::assertSame('Hallo', $zip->getFromName('dateien/allgemein/protokolle/protokoll.txt'));
        $zip->close();
        unlink($zipPath);
    }
}
