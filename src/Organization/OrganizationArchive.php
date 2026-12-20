<?php

declare(strict_types=1);

namespace App\Organization;

use App\Entity\Contact;
use App\Entity\Folder;
use App\Entity\Meeting;
use App\Entity\Membership;
use App\Entity\Organization;
use App\Entity\Poll;
use App\Entity\Resolution;
use App\Entity\WikiPage;
use App\Enum\Feature;
use App\Enum\PollKind;
use App\Service\FileStorage;
use App\Service\VCard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Archive of an organization as ZIP (for handovers, annual reports or a move): members, resolutions, meeting minutes,
 * ended polls with their protocol, handbook, files and contacts. Emails and the forum stay out (personal data of
 * third parties, volume). Only for admins (see OrganizationController::archive()).
 */
final readonly class OrganizationArchive
{
    public function __construct(
        private EntityManagerInterface $em,
        private FileStorage $storage,
        private Environment $twig,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Writes the archive to a temporary file and returns its path (the caller deletes it).
     */
    public function build(Organization $organization): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'archive');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $slugger = new AsciiSlugger('de');
        $slug = static fn (string $text): string => $slugger->slug($text)->lower()->toString() ?: 'ohne-titel';
        $sections = [];

        $memberships = $this->em->getRepository(Membership::class)->findBy(['organization' => $organization]);
        $zip->addFromString('mitglieder.csv', $this->csv(
            ['Name', 'E-Mail', 'Rolle', 'Funktion', 'Amtszeit bis', 'Stimmrecht', 'Mitglied seit'],
            array_map(fn (Membership $m): array => [
                $m->getUser()->getName(), $m->getUser()->getEmail(), $this->translator->trans($m->getRole()->label()),
                (string) $m->getPosition(), (string) $m->getTermEndsOn()?->format('Y-m-d'), $m->hasVotingRight() ? 'ja' : 'nein',
                $m->getCreatedAt()->format('Y-m-d'),
            ], $memberships),
        ));
        $sections[] = ['file' => 'mitglieder.csv', 'label' => 'archive.members', 'count' => \count($memberships)];

        if ($organization->hasFeature(Feature::Resolutions)) {
            $resolutions = $this->em->getRepository(Resolution::class)->findBy(['organization' => $organization], ['decidedOn' => 'ASC']);
            $zip->addFromString('beschluesse.csv', $this->csv(
                ['Nummer', 'Datum', 'Titel', 'Text', 'Angenommen', 'Ja', 'Nein', 'Enthaltungen', 'Sitzung', 'Umsetzung', 'Öffentlich'],
                array_map(fn (Resolution $r): array => [
                    $r->getNumber(), $r->getDecidedOn()->format('Y-m-d'), $r->getTitle(), $r->getText(), $r->isAdopted() ? 'ja' : 'nein',
                    (string) $r->getVotesYes(), (string) $r->getVotesNo(), (string) $r->getVotesAbstain(), (string) $r->getMeeting()?->getTitle(),
                    $this->translator->trans($r->getProgress()->label()), $r->isPublic() ? 'ja' : 'nein',
                ], $resolutions),
            ));
            $sections[] = ['file' => 'beschluesse.csv', 'label' => 'archive.resolutions', 'count' => \count($resolutions)];
        }

        if ($organization->hasFeature(Feature::Meetings)) {
            $meetings = $this->em->getRepository(Meeting::class)->findBy(['organization' => $organization], ['startsAt' => 'ASC']);
            foreach ($meetings as $meeting) {
                $zip->addFromString('sitzungen/'.$meeting->getStartsAt()->format('Y-m-d').'-'.$slug($meeting->getTitle()).'-'.$meeting->getId().'.html',
                    $this->twig->render('meeting/print.html.twig', ['meeting' => $meeting, 'pack' => true]));
            }
            $sections[] = ['file' => 'sitzungen/', 'label' => 'archive.meetings', 'count' => \count($meetings)];
        }

        if ($organization->hasFeature(Feature::Polls)) {
            $polls = array_filter($this->em->getRepository(Poll::class)->findBy(['organization' => $organization], ['createdAt' => 'ASC']),
                static fn (Poll $p): bool => $p->isEnded() && PollKind::Schedule !== $p->getKind());
            foreach ($polls as $poll) {
                $zip->addFromString('abstimmungen/'.($poll->getClosedAt() ?? $poll->getCreatedAt())->format('Y-m-d').'-'.$slug($poll->getTitle()).'-'.$poll->getId().'.html',
                    $this->twig->render('poll/protocol.html.twig', ['poll' => $poll, 'pack' => true]));
            }
            $sections[] = ['file' => 'abstimmungen/', 'label' => 'archive.polls', 'count' => \count($polls)];
        }

        if ($organization->hasFeature(Feature::Wiki)) {
            $pages = $this->em->getRepository(WikiPage::class)->findBy(['organization' => $organization]);
            foreach ($pages as $page) {
                $folder = implode('/', array_map(static fn (WikiPage $p): string => $slug($p->getTitle()), \array_slice($page->getPath(), 0, -1)));
                $zip->addFromString('handbuch/'.('' === $folder ? '' : $folder.'/').$slug($page->getTitle()).'.md', '# '.$page->getTitle()."\n\n".$page->getBody()."\n");
            }
            $sections[] = ['file' => 'handbuch/', 'label' => 'archive.wiki', 'count' => \count($pages)];
        }

        if ($organization->hasFeature(Feature::Files)) {
            $count = 0;
            foreach ($this->em->getRepository(Folder::class)->findBy(['organization' => $organization, 'parent' => null]) as $root) {
                $count += $this->addFolder($zip, $root, 'dateien/'.$slug($root->getName()), $slug);
            }
            $sections[] = ['file' => 'dateien/', 'label' => 'archive.files', 'count' => $count];
        }

        if ($organization->hasFeature(Feature::Contacts)) {
            $contacts = $this->em->getRepository(Contact::class)->findBy(['organization' => $organization]);
            $zip->addFromString('kontakte.vcf', VCard::export($contacts));
            $sections[] = ['file' => 'kontakte.vcf', 'label' => 'archive.contacts', 'count' => \count($contacts)];
        }

        $zip->addFromString('index.html', $this->twig->render('organization/archive_index.html.twig', [
            'organization' => $organization,
            'sections' => $sections,
            'created' => new \DateTimeImmutable(),
        ]));
        $zip->close();

        return $path;
    }

    /**
     * Adds the files of a folder and its subfolders (current version of each file).
     *
     * @param \Closure(string): string $slug
     */
    private function addFolder(\ZipArchive $zip, Folder $folder, string $prefix, \Closure $slug): int
    {
        $count = 0;
        $names = [];
        foreach ($folder->getFiles() as $file) {
            $absolute = $this->storage->absolutePath($file->getStoragePath());
            if (!is_file($absolute)) {
                continue;
            }
            // two files with the same name in one folder: keep both
            $name = $file->getFilename();
            if (isset($names[$name])) {
                $name = pathinfo($name, \PATHINFO_FILENAME).'-'.$file->getId().('' !== pathinfo($name, \PATHINFO_EXTENSION) ? '.'.pathinfo($name, \PATHINFO_EXTENSION) : '');
            }
            $names[$name] = true;
            $zip->addFile($absolute, $prefix.'/'.str_replace(['/', '\\'], '-', $name));
            ++$count;
        }
        foreach ($folder->getChildren() as $child) {
            $count += $this->addFolder($zip, $child, $prefix.'/'.$slug($child->getName()), $slug);
        }

        return $count;
    }

    /**
     * CSV for spreadsheets: UTF-8 with BOM, semicolon (German Excel).
     *
     * @param list<string>       $header
     * @param list<list<string>> $rows
     */
    private function csv(array $header, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if (false === $handle) {
            return '';
        }
        fwrite($handle, "\u{FEFF}");
        foreach ([$header, ...$rows] as $row) {
            fputcsv($handle, $row, ';', '"', '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
