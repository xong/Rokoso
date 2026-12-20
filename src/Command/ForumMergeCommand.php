<?php

declare(strict_types=1);

namespace App\Command;

use App\Community\InternalForumMerger;
use App\Entity\Organization;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Takes the internal forum of an organization over into the forum of its public page (as the button in the forum does).
 */
#[AsCommand(name: 'app:forum:merge', description: 'Internes Forum einer Organisation ins Forum der öffentlichen Seite übernehmen')]
final readonly class ForumMergeCommand
{
    public function __construct(
        private InternalForumMerger $merger,
        private EntityManagerInterface $em,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('ID der Organisation')] int $organization, #[Option('Nur zählen, nichts speichern')] bool $dryRun = false,
        #[Option('Bei schon übernommenen Foren: Abstimmungen, Aufgaben, Projekte, Beobachten und Gemerktes nachziehen')] bool $relink = false): int
    {
        $org = $this->em->find(Organization::class, $organization);
        if (null === $org) {
            $io->error('Organisation nicht gefunden.');

            return 1;
        }
        if ($relink) {
            $io->success(\sprintf('%d Verknüpfung(en) übertragen.', $this->merger->relink($org)));

            return 0;
        }
        if (null !== $blocker = $this->merger->blocker($org)) {
            $io->error($this->translator->trans($blocker));

            return 1;
        }
        $result = $this->merger->merge($org, $dryRun);
        $io->success(\sprintf('%s%d Kategorie(n), %d Thema/Themen, %d Beiträge, %d neue Forenprofile.',
            $dryRun ? 'Probelauf: ' : '', $result['categories'], $result['topics'], $result['posts'], $result['profiles']));

        return 0;
    }
}
