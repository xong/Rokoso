<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Attachment;
use App\Entity\Folder;
use App\Entity\MailAccount;
use App\Entity\Message;
use App\Entity\StoredFile;
use App\Enum\MessageFolder;
use App\Search\FileTextIndexer;
use App\Search\TextExtractor;
use App\Service\AttachmentStorage;
use App\Service\FileStorage;
use App\Tests\AppTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The search finds words inside PDFs of the file area and of mail attachments once app:files:index has read them.
 */
final class PdfSearchTest extends AppTestCase
{
    public function testFilesAndAttachmentsAreFoundByTheirText(): void
    {
        $user = $this->createUser();
        $org = $this->createOrganization($user);
        $account = $this->createMailAccount($org);
        $folder = (new Folder($org, $user))->setName('Haushalt');
        $this->em()->persist($folder);

        $files = self::getContainer()->get(FileStorage::class);
        $pdf = self::pdf('Haushaltsplan 2027: Zuschuss für den Laternenumzug der Kita Sonnenschein');
        $file = new StoredFile($folder, 'plan-2027.pdf', 'application/pdf', \strlen($pdf), $files->store($pdf), $user);
        $broken = new StoredFile($folder, 'kaputt.pdf', 'application/pdf', 7, $files->store('kaputt'), $user);
        $this->em()->persist($file);
        $this->em()->persist($broken);

        $attachments = self::getContainer()->get(AttachmentStorage::class);
        $mailAccount = $this->em()->find(MailAccount::class, $account->getId()) ?? $account;
        $message = (new Message())->setMailAccount($mailAccount)->setFolder(MessageFolder::Inbox)->setFrom('eva@example.org', 'Eva')
            ->setSubject('Unterlagen')->setBody('Anbei die Satzung.');
        $statute = self::pdf('Satzung des Stadtelternrats, Paragraf 7: Briefwahl');
        $message->addAttachment(new Attachment($message, 'satzung.pdf', 'application/octet-stream', \strlen($statute), $attachments->store($statute)));
        $this->em()->persist($message);
        $this->em()->flush();

        // not read yet: only the file names count
        $this->login($user);
        $this->client->request('GET', '/search?q=Laternenumzug');
        self::assertSelectorTextNotContains('main', 'plan-2027.pdf');

        $tester = new CommandTester(new Application(self::$kernel ?? self::bootKernel())->find('app:files:index'));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('3 Datei(en) gelesen', $tester->getDisplay());

        $this->em()->clear();
        $read = $this->em()->find(StoredFile::class, $file->getId());
        self::assertNotNull($read?->getTextIndexedAt());
        self::assertStringContainsString('für den Laternenumzug', (string) $read->getTextContent());
        $failed = $this->em()->find(StoredFile::class, $broken->getId());
        self::assertNotNull($failed?->getTextIndexedAt());
        self::assertNull($failed->getTextContent());

        $this->client->request('GET', '/search?q=Laternenumzug');
        self::assertSelectorTextContains('main', 'plan-2027.pdf');
        self::assertSelectorTextContains('[data-test="text-snippet"]', 'Zuschuss für den Laternenumzug');

        $this->client->request('GET', '/mail?q=Briefwahl');
        self::assertSelectorTextContains('main', 'Unterlagen');
        $this->client->request('GET', '/mail?q=Briefwahl+Laternenumzug');
        self::assertSelectorTextNotContains('main', 'Unterlagen');

        // nothing left to read; a new version is read again
        self::assertSame(0, self::getContainer()->get(FileTextIndexer::class)->run());
        $read = $this->em()->find(StoredFile::class, $file->getId());
        self::assertNotNull($read);
        $read->replaceWith('plan-2028.pdf', 'application/pdf', \strlen($pdf), $files->store(self::pdf('Haushaltsplan 2028')), $read->getUploadedBy());
        $this->em()->flush();
        self::assertSame(1, self::getContainer()->get(FileTextIndexer::class)->run());
        $this->client->request('GET', '/search?q=Laternenumzug');
        self::assertSelectorTextNotContains('main', 'plan-2028.pdf');
    }

    public function testNormalizeAndSupportedTypes(): void
    {
        self::assertSame('Kita Sonnenschein Haushalt', TextExtractor::normalize("Kita\n\n  Sonnenschein\t\x00Haushalt  "));
        self::assertSame('Größe', TextExtractor::normalize(mb_convert_encoding('Größe', 'Windows-1252', 'UTF-8')));
        self::assertTrue(TextExtractor::supports('application/octet-stream', 'Protokoll.PDF'));
        self::assertFalse(TextExtractor::supports('image/png', 'foto.png'));
    }

    /** A one-page PDF with the text in Helvetica, enough for the parser. */
    private static function pdf(string $text): string
    {
        $content = 'BT /F1 12 Tf 72 720 Td ('.addcslashes(mb_convert_encoding($text, 'Windows-1252', 'UTF-8'), '()\\').') Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.\strlen($content)." >>\nstream\n".$content."\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = \strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = \strlen($pdf);
        $pdf .= "xref\n0 ".(\count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= \sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer << /Size '.(\count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
