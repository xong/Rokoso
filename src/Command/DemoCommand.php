<?php

declare(strict_types=1);

namespace App\Command;

use App\Community\CommunityGroups;
use App\Community\CommunityPosting;
use App\Community\Viewer;
use App\Entity\AgendaItem;
use App\Entity\Attendance;
use App\Entity\CalendarItem;
use App\Entity\Comment;
use App\Entity\CommunityCategory;
use App\Entity\CommunityMember;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\Contact;
use App\Entity\ContactGroup;
use App\Entity\Draft;
use App\Entity\EventSignup;
use App\Entity\Facility;
use App\Entity\FileShare;
use App\Entity\Folder;
use App\Entity\ForumBoard;
use App\Entity\ForumPost;
use App\Entity\ForumTopic;
use App\Entity\MailAccount;
use App\Entity\MailRule;
use App\Entity\Meeting;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\Poll;
use App\Entity\PollAnswer;
use App\Entity\PollBallot;
use App\Entity\PollOption;
use App\Entity\Project;
use App\Entity\PublicSettings;
use App\Entity\PublicTopic;
use App\Entity\Resolution;
use App\Entity\ShelfItem;
use App\Entity\Signature;
use App\Entity\StoredFile;
use App\Entity\Survey;
use App\Entity\SurveyQuestion;
use App\Entity\SurveyResponse;
use App\Entity\TextSnippet;
use App\Entity\User;
use App\Entity\Watch;
use App\Entity\WikiPage;
use App\Enum\AttendanceStatus;
use App\Enum\CalendarItemType;
use App\Enum\CommunityAccess;
use App\Enum\CommunityGroupVisibility;
use App\Enum\FacilityRole;
use App\Enum\MailEncryption;
use App\Enum\MailRuleField;
use App\Enum\MessageType;
use App\Enum\NotificationType;
use App\Enum\OrganizationRole;
use App\Enum\PollKind;
use App\Enum\Recurrence;
use App\Enum\SurveyQuestionType;
use App\Enum\TaskStatus;
use App\Mail\ComposeData;
use App\Mail\MailSynchronizer;
use App\Meeting\MeetingService;
use App\Repository\UserRepository;
use App\Service\FileStorage;
use App\Service\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Local demo data: user demo@rokoso.test (password "demo-passwort"), organization, projects and a mail
 * account on the GreenMail container from compose.yaml. Optionally sends sample mails into the mailbox.
 */
#[AsCommand(name: 'app:demo', description: 'Demodaten für die lokale Entwicklung anlegen')]
final readonly class DemoCommand
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private SecretBox $secretBox,
        private MailSynchronizer $synchronizer,
        private UrlGeneratorInterface $urls,
        private MeetingService $meetings,
        private FileStorage $files,
        private CommunityPosting $posting,
        private CommunityGroups $groups,
        // in dev the debug collectors (queries, logs, events) keep growing – too much for the many demo topics
        #[Autowire('@services_resetter')]
        private ResetInterface $resetter,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Beispiel-E-Mails an das GreenMail-Postfach schicken')] bool $mails = false): int
    {
        $user = $this->users->findOneByEmail('demo@rokoso.test');
        if (null === $user) {
            $user = (new User())->setEmail('demo@rokoso.test')->setName('Dana Demo')->setVerified(true)->setPlatformAdmin(true);
            $user->setPassword($this->hasher->hashPassword($user, 'demo-passwort'));
            $user->resetCalendarToken();
            $this->em->persist($user);

            $colleague = (new User())->setEmail('kim@rokoso.test')->setName('Kim Kollegin')->setVerified(true);
            $colleague->setPassword($this->hasher->hashPassword($colleague, 'demo-passwort'));
            $this->em->persist($colleague);

            $org = (new Organization())->setName('SEV Musterstadt')->setColor('#2563eb')
                ->setDescription('Stadtelternvertretung der Musterstädter Schulen');
            $org->addMember($user, OrganizationRole::Admin)->setPosition('Vorsitz');
            $org->addMember($colleague, OrganizationRole::Member)->setPosition('Schriftführung')
                ->setTermEndsOn(new \DateTimeImmutable('31 July next year'));
            $guest = (new User())->setEmail('gast@rokoso.test')->setName('Gerd Gastmitglied')->setVerified(true);
            $guest->setPassword($this->hasher->hashPassword($guest, 'demo-passwort'));
            $this->em->persist($guest);
            $org->addMember($guest, OrganizationRole::Member)->setVotingRight(false);
            $this->em->persist($org);

            $projects = [];
            foreach (['Schulwegsicherheit' => '#16a34a', 'Elternabend Herbst' => '#ea580c'] as $name => $color) {
                $projects[] = $project = (new Project($user))->setName($name)->setColor($color)->setOrganization($org);
                $this->em->persist($project);
            }
            $projects[0]->setLead($colleague);
            $projects[1]->setLead($user);
            $this->em->persist((new Project($user))->setName('Sommerfest 2025')->setColor('#a855f7')->setOrganization($org)->archive());

            // external guest: sees only the released project
            $school = (new User())->setEmail('schule@rokoso.test')->setName('Sabine Schulleitung')->setVerified(true);
            $school->setPassword($this->hasher->hashPassword($school, 'demo-passwort'));
            $this->em->persist($school);
            $org->addMember($school, OrganizationRole::Guest)->setVotingRight(false)->setPosition('Schulleitung GS Nord')->addGuestProject($projects[0]);
            $this->createWiki($org, $user, $colleague);

            $principals = (new ContactGroup($org))->setName('Schulleitungen')->setDescription('Alle Schulleitungen im Stadtgebiet');
            $councils = (new ContactGroup($org))->setName('Elternbeiräte')->setDescription('Vorsitzende der Schulelternbeiräte');
            $this->em->persist($principals);
            $this->em->persist($councils);
            $contacts = [];
            foreach ([
                ['Eva', 'Elternteil', 'GS Nord', 'Vorsitzende Elternbeirat', 'eva@example.org', $councils],
                ['Jonas', 'Becker', 'Gymnasium am Park', 'Vorsitzender Elternbeirat', 'jonas.becker@example.org', $councils],
                ['Petra', 'Lang', 'GS Nord', 'Schulleiterin', 'lang@gs-nord.example.org', $principals],
                ['Uwe', 'Krämer', 'Gymnasium am Park', 'Schulleiter', 'kraemer@gymnasium.example.org', $principals],
                ['Aylin', 'Demir', 'Gesamtschule Süd', 'Schulleiterin', 'demir@gesamtschule.example.org', $principals],
                [null, null, 'Schulamt Musterstadt', null, 'info@schulamt.example.org', null],
            ] as [$first, $last, $company, $position, $email, $group]) {
                $contacts[] = $contact = (new Contact($user))->setFirstName($first)->setLastName($last)->setCompany($company)
                    ->setPosition($position)->setEmail($email)->setOrganization($org);
                $group?->addContact($contact);
                $this->em->persist($contact);
            }
            $this->em->persist(Comment::onContact($contacts[2], $colleague)->setBody('Bevorzugt Anrufe vormittags, E-Mails beantwortet sie meist erst am Wochenende.'));
            $this->createFacilities($org, $user);

            $monday = new \DateTimeImmutable('monday this week');
            $board = (new CalendarItem($user))->setTitle('Vorstandstreffen')->setOrganization($org)->setLocation('Rathaus, Raum 2')
                ->setStartsAt($monday->setTime(19, 0))->setEndsAt($monday->setTime(21, 0))
                ->setRecurrence(Recurrence::Weekly)->setRecurrenceInterval(2)->addParticipant($user)->addParticipant($colleague);
            // One meeting moved to Tuesday at another place, one cancelled (holidays)
            $board->exceptionFor($monday->modify('+14 days'))->setStartsAt($monday->modify('+15 days')->setTime(18, 30))
                ->setEndsAt($monday->modify('+15 days')->setTime(20, 30))->setLocation('Schule am Park, Lehrerzimmer');
            $board->exceptionFor($monday->modify('+42 days'))->setCancelled(true);
            $this->em->persist($board);
            $parentsEvening = (new CalendarItem($user))->setTitle('Elternabend')->setOrganization($org)->setProject($projects[1])
                ->setStartsAt($monday->modify('+9 days')->setTime(19, 30))->setEndsAt($monday->modify('+9 days')->setTime(21, 0))->setLocation('Aula')
                ->setDescription("Infoabend für alle Eltern der Stadt.\nThemen: Schulwege, Ganztag, Elternbeiräte.")
                ->setPublic(true)->setSignup(true)->setSignupLimit(80)->setReminderMinutes(2880)
                ->setGuestEmails("schulleitung@schule-am-park.example\npresse@musterstadt.example");
            $this->em->persist($parentsEvening);
            $this->em->persist(new EventSignup($parentsEvening, 'Eva Elternteil', 'eva@example.org', 2));
            $councils->setPublicSubscribe(true);
            $this->em->persist((new CalendarItem($user))->setTitle('Protokoll verschicken')->setType(CalendarItemType::Task)->setOrganization($org)
                ->setStartsAt($monday->modify('+3 days')->setTime(12, 0))->addAssignee($colleague));

            $note = (new Message(MessageType::Internal))->setAuthor($colleague)->setFrom($colleague->getEmail(), $colleague->getName())
                ->addRecipientUser($user)->setSubject('Willkommen in Rokoso')
                ->setBody("Hallo,\n\nhier können wir Mails gemeinsam bearbeiten, kommentieren und Verantwortliche festlegen. Für Absprachen in der Gruppe nutzen wir das Forum.\n\nKim");
            $this->em->persist($note);

            $minutes = (new Folder($org, $user))->setName('Protokolle');
            $this->em->persist($minutes);
            $this->em->persist((new Folder($org, $user, $minutes))->setName('2026'));
            $this->em->persist((new Folder($org, $user))->setName('Schulwege')->setProject($projects[0]));

            $general = (new ForumBoard($org, $user))->setName('Allgemeines')->setDescription('Alles, was nicht in einen anderen Bereich passt');
            $this->em->persist($general);
            $this->em->persist((new ForumBoard($org, $user))->setName('Schulwege')->setProject($projects[0]));
            $topic = (new ForumTopic($general, $colleague))->setTitle('Termine für das neue Schuljahr');
            $topic->addPost((new ForumPost($topic, $colleague))->setBody("Hallo zusammen,\n\nwelche Termine stehen schon fest?\n\n- Gesamtelternbeirat\n- **Elternabend** im Herbst\n\nKim"));
            $topic->addPost((new ForumPost($topic, $user))->setBody('Der Elternabend ist eingetragen, siehe *Kalender*.'));
            $this->em->persist($topic);
            $this->em->persist((new CalendarItem($user))->setTitle('Sitzungsraum für den Herbst anfragen')->setType(CalendarItemType::Task)
                ->setOrganization($org)->setStartsAt(null)->setStatus(TaskStatus::InProgress)->addAssignee($user)->setSourceTopic($topic));
            $this->em->persist((new CalendarItem($user))->setTitle('Gefahrenstellen sammeln')->setType(CalendarItemType::Task)
                ->setOrganization($org)->setProject($projects[0])->setStartsAt(null)->addAssignee($user)->addAssignee($colleague));
            $this->em->persist((new CalendarItem($user))->setTitle('Einladung Elternabend verschicken')->setType(CalendarItemType::Task)
                ->setOrganization($org)->setProject($projects[1])->setStartsAt($monday->modify('+2 days')->setTime(18, 0))->addAssignee($user));
            $this->em->persist((new CalendarItem($colleague))->setTitle('Raum für den Elternabend buchen')->setType(CalendarItemType::Task)
                ->setOrganization($org)->setProject($projects[1])->setStartsAt($monday->modify('-2 days')->setTime(12, 0))->setStatus(TaskStatus::Done));
            $this->createMeetings($org, $user, $colleague, $guest, $projects);
            $this->createPolls($org, $user, $colleague, $topic, $projects);
            $this->createFiles($minutes, $user, $colleague, $note, $topic);
            $this->em->persist(new Watch($user, $general));
            $this->em->persist(new Watch($user, $projects[0]));
            $this->em->persist(new Watch($colleague, $topic));
            $this->em->flush();
            $topicUrl = $this->urls->generate('forum_topic_show', ['id' => $topic->getId()]);
            $this->em->persist(new Notification($user, NotificationType::Post, $topic->getTitle(), $topicUrl, $colleague));
            $this->em->persist(new Notification($colleague, NotificationType::Mentioned, $topic->getTitle(), $topicUrl, $user));

            $account = (new MailAccount($org))
                ->setName('Postfach SEV')
                ->setEmailAddress('sev@rokoso.test')
                ->setSenderName('SEV Musterstadt')
                ->setImapHost('127.0.0.1')->setImapPort(3143)->setImapEncryption(MailEncryption::None)
                ->setImapUsername('sev@rokoso.test')->setImapPassword($this->secretBox->encrypt('demo'))
                ->setSmtpHost('127.0.0.1')->setSmtpPort(3025)->setSmtpEncryption(MailEncryption::None);
            $this->em->persist($account);
            $this->em->persist((new MailRule($org))->setName('Rundbrief Landeselternrat')->setField(MailRuleField::From)
                ->setNeedle('newsletter@')->setMarkDone(true));
            $this->createWritingAids($org, $account, $user, $colleague);
            $this->createPublicPage($org, $account, $user, $colleague, $projects);
            $this->em->flush();
            $io->success('Demo angelegt: demo@rokoso.test / demo-passwort (und kim@rokoso.test, Gast schule@rokoso.test)');
        }
        if ($this->createCommunity()) {
            $io->writeln('Forum auf der öffentlichen Seite angelegt (eva@, bert@, lena@rokoso.test, Anmeldung per Link).');
        }
        if ($this->createLongTopic()) {
            $io->writeln('Langes Forenthema mit über 100 Antworten angelegt.');
        }
        if ($this->createManyTopics()) {
            $io->writeln('100 weitere Forenthemen angelegt.');
        }

        if ($mails) {
            $transport = Transport::fromDsn('smtp://127.0.0.1:3025?auto_tls=false');
            $samples = [
                ['Eva Elternteil <eva@example.org>', 'Zebrastreifen an der Grundschule Nord', "Hallo zusammen,\n\nwie ist der Stand beim Zebrastreifen? Die Kinder müssen dort jeden Morgen über die Straße.\n\nViele Grüße\nEva"],
                ['Schulamt Musterstadt <info@schulamt.example.org>', 'Einladung: Gesamtelternbeirat am 15.10.', "Sehr geehrte Damen und Herren,\n\nanbei die Einladung und Tagesordnung.\n\nMit freundlichen Grüßen\nSchulamt"],
                ['Bert Beispiel <bert@example.org>', 'Elternabend Herbst', "Wer kümmert sich um den Raum?\n\nBert", 'elternabend@example.org'],
                ['Eva Elternteil <eva@example.org>', 'Re: Elternabend Herbst', "Ich kann die Aula organisieren.\n\nEva", null, 'elternabend@example.org'],
                ['Landeselternrat <newsletter@ler.example.org>', 'Rundbrief Oktober', "Liebe Elternvertretungen,\n\nhier unsere Neuigkeiten.\n\nLandeselternrat"],
            ];
            foreach ($samples as $sample) {
                [$from, $subject, $text] = $sample;
                $email = (new Email())->from($from)->to('sev@rokoso.test')->subject($subject)->text($text)
                    ->html('<p>'.nl2br(htmlspecialchars($text)).'</p>');
                if (isset($sample[3])) {
                    $email->getHeaders()->addIdHeader('Message-ID', $sample[3]);
                }
                if (isset($sample[4])) {
                    $email->getHeaders()->addIdHeader('In-Reply-To', $sample[4]);
                    $email->getHeaders()->addIdHeader('References', $sample[4]);
                }
                if (str_contains($subject, 'Einladung')) {
                    $email->attach("Tagesordnung\n1. Begrüßung\n2. Schulwege\n", 'tagesordnung.txt', 'text/plain');
                }
                $transport->send($email);
            }
            $io->writeln('Beispiel-E-Mails verschickt.');
        }

        foreach ($this->em->getRepository(MailAccount::class)->findBy(['emailAddress' => 'sev@rokoso.test']) as $account) {
            $io->writeln(\sprintf('Abruf: %d neue E-Mail(s)%s', $this->synchronizer->sync($account), $account->getLastSyncError() ? ' – Fehler: '.$account->getLastSyncError() : ''));
            // Kim is answering the question about the zebra crossing: the hint "is writing" shows up for Dana
            $question = $this->em->getRepository(Message::class)->findOneBy(['mailAccount' => $account, 'subject' => 'Zebrastreifen an der Grundschule Nord']);
            $kim = $this->users->findOneByEmail('kim@rokoso.test');
            if (null !== $question && null !== $kim && 0 === $this->em->getRepository(Draft::class)->count(['original' => $question])) {
                $reply = new ComposeData();
                $reply->account = $account;
                $reply->original = $question;
                $reply->to = $question->getFromAddress();
                $reply->subject = 'Re: '.$question->getSubject();
                $reply->body = "Hallo Eva,\n\nwir haben das Thema beim Ordnungsamt angesprochen …";
                $this->em->persist((new Draft($kim, $account))->apply($reply));
                $this->em->flush();
            }
        }

        return 0;
    }

    /**
     * Public forum with categories, members (Dana moderates, Lena is new and waits for review), topics,
     * replies, likes, a solution and a bookmark. Added once, also to an existing demo.
     *
     * @return bool whether the forum was created
     */
    private function createCommunity(): bool
    {
        $settings = $this->em->getRepository(PublicSettings::class)->findOneBy(['slug' => 'sev-musterstadt']);
        $dana = $this->users->findOneByEmail('demo@rokoso.test');
        $kim = $this->users->findOneByEmail('kim@rokoso.test');
        if (null === $settings || null === $dana || null === $kim) {
            return false;
        }
        $org = $settings->getOrganization();
        $categories = $this->em->getRepository(CommunityCategory::class);
        if (0 < $this->em->getRepository(CommunityTopic::class)->count(['category' => $categories->findBy(['organization' => $org])])) {
            return false;
        }
        $settings->setForumEnabled(true);

        $general = $categories->findOneBy(['organization' => $org, 'slug' => 'allgemein'])
            ?? (new CommunityCategory($org))->setName('Allgemein')->setSlug('allgemein');
        $general->setDescription('Austausch über alles rund um Schule und Kita')->setPosition(1);
        $news = (new CommunityCategory($org))->setName('Ankündigungen')->setSlug('ankuendigungen')->setPosition(0)
            ->setDescription('Neuigkeiten der Stadtelternvertretung')->setColor(CommunityCategory::COLORS[2])->setModeratorsOnly(true);
        $way = (new CommunityCategory($org))->setName('Schulweg & Verkehr')->setSlug('schulweg')->setPosition(2)
            ->setDescription('Zebrastreifen, Elterntaxis, Laufbus und sichere Wege')->setColor(CommunityCategory::COLORS[1]);
        $questions = (new CommunityCategory($org))->setName('Fragen & Antworten')->setSlug('fragen')->setPosition(3)
            ->setDescription('Fragen zur Elternarbeit – die beste Antwort wird als Lösung markiert')->setColor(CommunityCategory::COLORS[3])->setSolutions(true);
        $internal = (new CommunityCategory($org))->setName('Elternvertretungen')->setSlug('elternvertretungen')->setPosition(4)
            ->setDescription('Nur für angemeldete Mitglieder: Austausch der Klassen- und Schulelternvertretungen')
            ->setColor(CommunityCategory::COLORS[4])->setAccess(CommunityAccess::Members);
        foreach ([$general, $news, $way, $questions, $internal] as $category) {
            $this->em->persist($category);
        }

        $mDana = $this->forumMember($org, $dana, 'dana', 'Vorsitz der Stadtelternvertretung Musterstadt')->setModerator(true);
        $mKim = $this->forumMember($org, $kim, 'kim', 'Schriftführung der Stadtelternvertretung');
        $eva = $this->forumMember($org, $this->forumUser('eva@rokoso.test', 'Eva Elternteil'), 'eva', 'Mutter von zwei Kindern an der Grundschule Nord');
        $bert = $this->forumMember($org, $this->forumUser('bert@rokoso.test', 'Bert Beispiel'), 'bert', null);
        $lena = $this->forumMember($org, $this->forumUser('lena@rokoso.test', 'Lena Neumann'), 'lena', null, 0);
        $this->em->flush();

        /** @var list<array{CommunityPost, string}> $dates */
        $dates = [];
        $as = static fn (CommunityMember $m): Viewer => new Viewer($settings, $m, $m->isModerator());
        $start = function (CommunityCategory $category, CommunityMember $author, string $title, string $body, string $when) use ($as, &$dates): CommunityTopic {
            $topic = (new CommunityTopic($category, $author))->setTitle($title);
            $dates[] = [$this->posting->createTopic($as($author), $topic, $body), $when];

            return $topic;
        };
        /** @param list<CommunityMember> $likes */
        $reply = function (CommunityTopic $topic, CommunityMember $author, string $body, string $when, array $likes = [], ?int $replyTo = null) use ($as, &$dates): CommunityPost {
            $post = $this->posting->reply($as($author), $topic, $body, $replyTo);
            $dates[] = [$post, $when];
            foreach ($likes as $like) {
                $this->posting->toggleLike($post, $like);
            }

            return $post;
        };
        $like = function (CommunityTopic $topic, CommunityMember ...$members): void {
            foreach ($members as $m) {
                $this->posting->toggleLike($this->firstPost($topic), $m);
            }
        };

        $welcome = $start($news, $mDana, 'Willkommen im Forum der Stadtelternvertretung!', "Schön, dass ihr da seid! Hier können sich Eltern aus allen Schulen und Kitas in Musterstadt austauschen, Fragen stellen und sich gegenseitig helfen.\n\n**Ein paar Regeln:**\n\n- Bleibt freundlich und sachlich – auch wenn es um ärgerliche Themen geht.\n- Nennt keine Namen von Kindern, Lehrkräften oder anderen Eltern.\n- Passt ein Beitrag nicht hierher, meldet ihn über die Fahne. Wir schauen ihn uns dann an.\n\nDie ersten Beiträge neuer Mitglieder schalten wir kurz frei, danach geht alles sofort online.\n\nViel Spaß beim Austauschen!\nDana für die Stadtelternvertretung", '-14 days');
        $welcome->setPinned(true);
        $like($welcome, $mKim, $eva, $bert);
        $reply($welcome, $eva, 'Super, dass es das jetzt gibt! Bisher lief bei uns alles über drei verschiedene Messenger-Gruppen 😅', '-13 days', [$mDana, $mKim, $bert]);
        $question = $reply($welcome, $bert, 'Danke für die klaren Regeln. Kann ich mich benachrichtigen lassen, wenn es in einem Thema etwas Neues gibt?', '-12 days');
        $reply($welcome, $mKim, '@bert ja: Oben in jedem Thema kannst du „Beobachten“ wählen. Ob du zusätzlich E-Mails bekommst, stellst du in deinen Einstellungen ein.', '-12 days +2 hours', [$bert], $question->getNumber());

        $crossing = $start($way, $eva, 'Zebrastreifen an der Grundschule Nord – wer macht mit?', "Hallo zusammen,\n\nan der Kreuzung Hauptstraße/Schulweg vor der Grundschule Nord gibt es immer noch keinen Zebrastreifen. Morgens ist dort wegen der Elterntaxis viel los, und die Kinder laufen zwischen den Autos durch.\n\nIch würde gerne Unterschriften sammeln und das Thema an die Stadt geben. Wer macht mit?", '-6 days');
        $like($crossing, $bert, $mKim, $mDana);
        $reply($crossing, $bert, 'Bin dabei! Mein Sohn geht dort in die 2. Klasse. Ich kann vor den Herbstferien an zwei Morgen an der Schule stehen und Unterschriften sammeln.', '-6 days +3 hours', [$eva]);
        $plan = $reply($crossing, $mKim, 'Danke, @eva! Wir haben das Thema schon beim Ordnungsamt angesprochen. Eine Unterschriftenliste hilft uns im Gespräch sehr. Ich bringe es in die nächste Sitzung der Stadtelternvertretung ein.', '-5 days', [$eva, $bert]);
        $reply($crossing, $eva, "> Ich bringe es in die nächste Sitzung der Stadtelternvertretung ein.\n\nPrima, dann bereite ich eine Liste vor und stelle sie hier rein.", '-5 days +4 hours', [], $plan->getNumber());
        $status = $reply($crossing, $mDana, 'Kurzer Zwischenstand: Die Stadt prüft den Standort, eine Verkehrszählung ist für November geplant. Wir bleiben dran und melden uns hier, sobald es Neues gibt.', '-2 days', [$eva, $bert, $mKim]);
        $this->posting->toggleBookmark($status, $eva);

        $election = $start($questions, $bert, 'Wie läuft die Wahl der Schulelternvertretung ab?', 'Ich bin zum ersten Mal Klassenelternvertreter und frage mich, wie die Wahl der Schulelternvertretung abläuft. Wer lädt dazu ein, und worauf muss ich achten?', '-4 days');
        $reply($election, $eva, 'Bei uns hat die Schulleitung eingeladen, ungefähr drei Wochen nach den Wahlen in den Klassen. Mehr weiß ich leider auch nicht.', '-4 days +2 hours');
        $answer = $reply($election, $mKim, "Eingeladen wird von der bisherigen Vorsitzenden der Schulelternvertretung, sonst von der Schulleitung. Wählbar sind alle Klassenelternvertretungen.\n\nWichtig:\n\n1. Einladung mit Tagesordnung rechtzeitig verschicken\n2. Ein Protokoll führen (wer wurde mit wie vielen Stimmen gewählt?)\n3. Das Ergebnis der Schulleitung und uns mitteilen\n\nWir haben ein Merkblatt zu den Elternwahlen – schreib uns gerne über das Kontaktformular.", '-3 days', [$bert, $eva, $mDana]);
        $reply($election, $bert, 'Danke, @kim, das hilft mir sehr!', '-3 days +4 hours', [$mKim]);
        $this->posting->markSolution($election, $answer, $bert);

        $taxis = $start($general, $eva, 'Elterntaxis vor der Schule – was hilft bei euch?', 'Bei uns stehen morgens die Autos in zweiter Reihe. Habt ihr Ideen, was dagegen wirklich hilft? Hol- und Bringzonen, Laufbus, Aktionstage?', '-1 day');
        $reply($taxis, $bert, 'Wir haben seit dem Sommer einen **Laufbus**: Treffpunkt an der Bäckerei, ein Elternteil läuft vorneweg. Die Kinder finden es super, und es kommen deutlich weniger Autos.', '-20 hours', [$eva, $mDana]);
        $reply($taxis, $mKim, 'Eine Hol- und Bringzone ein paar hundert Meter vor der Schule hat an der Grundschule Süd gut funktioniert. Wichtig war, dass die Schulleitung mitgezogen hat.', '-3 hours');

        $council = $start($internal, $mKim, 'Vorbereitung Gesamtelternbeirat am Donnerstag', "Für Donnerstag sammeln wir Themen. Bisher auf der Liste:\n\n1. Schulwegsicherheit (Zebrastreifen Grundschule Nord)\n2. Ganztag: Stand der Planungen\n3. Digitale Elternbriefe\n\nWas fehlt noch?", '-2 days');
        $reply($council, $mDana, 'Bitte noch die Sanierung der Turnhalle aufnehmen, dazu kamen mehrere Nachfragen.', '-1 day', [$mKim]);

        $party = $start($news, $mDana, 'Rückblick: Sommerfest', 'Danke an alle, die beim Sommerfest mitgeholfen haben! Rund 400 Gäste, 38 Kuchen und ein trockener Nachmittag – besser hätte es nicht laufen können.', '-2 months');
        $reply($party, $eva, 'Es war wunderschön, danke an das ganze Team!', '-2 months +1 day', [$mDana]);
        $party->setClosed(true);

        // new member: the first topic waits for review by the moderators
        $start($general, $lena, 'Hallo aus der Kita Sonnenschein', 'Hallo, ich bin Lena und seit Kurzem Elternvertreterin in der Kita Sonnenschein. Gibt es hier auch andere Kita-Eltern? Ich würde mich gern über Erfahrungen mit dem Kita-Beirat austauschen.', '-30 minutes');

        // closed group of a class (instead of a messenger group): Eva leads, Bert and Dana are members
        $class = $this->groups->create($as($eva), 'Klasse 3a – Grundschule Nord', 'Eltern der 3a: Absprachen, Fahrgemeinschaften, Ausflüge', CommunityGroupVisibility::Hidden, true);
        $this->groups->join($class, $bert, false, $eva);
        $this->groups->join($class, $mDana, false, $eva);
        $trip = $start($class->getCategory(), $eva, 'Wandertag am Freitag: Wer begleitet?', 'Frau Berger sucht noch zwei Eltern, die am Freitag mit zum Wildgehege kommen. Treffpunkt 8 Uhr am Schultor, zurück gegen 13 Uhr.', '-1 day');
        $reply($trip, $bert, 'Ich kann mitkommen! Soll ich der Schule Bescheid geben oder machst du das?', '-20 hours', [$eva]);
        $reply($trip, $eva, '@bert super, danke – ich sage Frau Berger Bescheid.', '-19 hours', [$bert]);

        $this->backdate($dates, [$welcome, $crossing, $election, $taxis, $council, $party, $trip]);

        return true;
    }

    /**
     * A long discussion with more than 100 replies (paging, timeline, jumping to unread posts). Added once.
     *
     * @return bool whether the topic was created
     */
    private function createLongTopic(): bool
    {
        $title = 'Ganztag an der Grundschule – wie läuft es bei euch?';
        $settings = $this->em->getRepository(PublicSettings::class)->findOneBy(['slug' => 'sev-musterstadt']);
        $category = null === $settings ? null : $this->em->getRepository(CommunityCategory::class)
            ->findOneBy(['organization' => $settings->getOrganization(), 'slug' => 'allgemein']);
        if (null === $settings || null === $category || null !== $this->em->getRepository(CommunityTopic::class)->findOneBy(['category' => $category, 'title' => $title])) {
            return false;
        }
        $org = $settings->getOrganization();
        $members = $this->em->getRepository(CommunityMember::class);
        $dana = $members->findOneBy(['organization' => $org, 'username' => 'dana']) ?? $members->findOneBy(['organization' => $org, 'moderator' => true]);
        if (null === $dana) {
            return false;
        }
        $jana = $this->forumMember($org, $this->forumUser('jana@rokoso.test', 'Jana Jakobs'), 'jana', 'Elternvertreterin an der Grundschule Süd');
        $people = [$jana, $this->forumMember($org, $this->forumUser('tom@rokoso.test', 'Tom Torres'), 'tom', null),
            $this->forumMember($org, $this->forumUser('mo@rokoso.test', 'Mo Mertens'), 'mo', 'Papa von Zwillingen, 3. Klasse'),
            $this->forumMember($org, $this->forumUser('sina@rokoso.test', 'Sina Schulz'), 'sina', null),
            $this->forumMember($org, $this->forumUser('paul@rokoso.test', 'Paul Petersen'), 'paul', 'Hortbeirat')];
        $this->em->flush();
        foreach (['eva', 'bert', 'kim'] as $username) {
            $known = $members->findOneBy(['organization' => $org, 'username' => $username]);
            if (null !== $known && $known->isTrusted()) {
                $people[] = $known;
            }
        }
        $as = static fn (CommunityMember $m): Viewer => new Viewer($settings, $m, $m->isModerator());

        $statements = [
            'Bei uns endet der Ganztag um 16 Uhr, für Berufstätige ist das oft zu früh.',
            'Das Mittagessen ist seit dem Anbieterwechsel deutlich besser geworden.',
            'Die Hausaufgabenbetreuung klappt gut, die Kinder kommen fertig nach Hause.',
            'Leider wechseln die Betreuerinnen und Betreuer sehr oft, das merkt man bei den Kindern.',
            'Es fehlt ein ruhiger Raum, in den sich die Kinder zurückziehen können.',
            'Die AGs am Nachmittag sind toll – Chor, Fußball und eine Garten-AG.',
            'Die Ferienbetreuung gibt es bei uns nur drei Wochen im Sommer, das reicht nicht.',
            'Ein fester Ansprechpartner für Eltern würde viel helfen.',
            'Die Kosten für das Essen sind für einige Familien eine echte Hürde.',
            'Wir haben einen Elternstammtisch zum Ganztag gegründet, der trifft sich einmal im Monat.',
            'Die Räume sind vormittags Klassenzimmer und nachmittags Betreuung – das ist eng.',
            'Gut finde ich, dass Lehrkräfte und Hort sich inzwischen regelmäßig absprechen.',
            'Freitags endet die Betreuung schon um 14 Uhr, das ist für viele schwierig.',
            'Die Anmeldung lief bei uns komplett digital und war unkompliziert.',
            'Mein Kind ist nach dem langen Tag oft sehr müde.',
            'Bewegung kommt zu kurz, der Schulhof ist nachmittags oft gesperrt.',
            'Die Stadt hat zusätzliche Stellen angekündigt, aber noch ist davon nichts zu sehen.',
            'Mit dem Rechtsanspruch auf Ganztag werden die Plätze noch knapper, fürchte ich.',
            'Bei Krankheit im Team fällt die Betreuung manchmal kurzfristig aus.',
            'Ein Wochenplan per App wäre super, damit man weiß, was nachmittags passiert.',
            'Die Kinder dürfen das Essen mit aussuchen, das kommt gut an.',
            'Es gibt zu wenige Plätze, einige Familien stehen auf der Warteliste.',
            'Das Team gibt sich wirklich Mühe, trotz der schwierigen Lage.',
            'Wir wünschen uns mehr Ausflüge, gerade in den Ferien.',
            'Inklusion ist ein großes Thema – am Nachmittag fehlen Schulbegleitungen.',
            'Der Übergang vom Unterricht in die Betreuung ist oft chaotisch.',
        ];
        $reactions = [
            'Das kann ich nur bestätigen.', 'Spannend, so kenne ich das gar nicht.', 'Genau das ist bei uns auch das Problem.',
            'Danke für den Tipp, das probiere ich aus!', 'Das sollten wir in den Gesamtelternbeirat mitnehmen.',
            'Bei uns ist es zum Glück anders.', 'Gute Idee! Wer kümmert sich darum?', 'Das sehe ich etwas anders.',
        ];
        $updates = [
            60 => "**Zwischenstand der Stadtelternvertretung:** Wir haben eure Punkte gesammelt – Betreuungszeiten, Personalwechsel, Ferienbetreuung und Räume – und bringen sie in den Gesamtelternbeirat ein.\n\nDanke für die vielen Beiträge, diskutiert gern weiter!",
            110 => 'Kurzes Update: Das Schulamt hat zugesagt, die Ferienbetreuung für das nächste Jahr gemeinsam mit uns zu planen. Termine folgen hier.',
        ];

        /** @var list<array{CommunityPost, string}> $dates */
        $dates = [];
        $topic = (new CommunityTopic($category, $jana))->setTitle($title);
        $first = $this->posting->createTopic($as($jana), $topic, "Seit diesem Schuljahr ist unsere Tochter im Ganztag. Mich interessiert, wie es an anderen Schulen läuft: Wie lange geht die Betreuung, wie ist das Essen, was klappt gut und was nicht?\n\nSammeln wir hier gern alles – die Stadtelternvertretung liest mit.");
        $dates[] = [$first, '-21 days'];
        /** @var array<int, array{string, CommunityMember}> $texts */
        $texts = [];
        // fixed seed: the same discussion on every run
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(2026));
        $previous = $jana;
        for ($i = 1; $i <= 125; ++$i) {
            do {
                $author = $people[$random->getInt(0, \count($people) - 1)];
            } while ($author === $previous);
            $statement = $statements[($i * 7) % \count($statements)];
            $reaction = $reactions[$i % \count($reactions)];
            $replyTo = null;
            if (isset($updates[$i])) {
                $author = $dana;
                $body = $updates[$i];
            } elseif ($i > 5 && 4 === $i % 9) {
                $replyTo = $i - 1 - $i % 6;
                $body = '> '.$texts[$replyTo][0]."\n\n".$reaction.' '.$statement;
            } elseif ($i > 3 && 7 === $i % 13) {
                $body = '@'.$texts[$i - 2][1]->getUsername().' '.$reaction.' '.$statement;
            } else {
                $body = (1 === $i % 4 ? $reaction.' ' : '').$statement.(0 === $i % 3 ? ' '.$statements[($i * 11 + 5) % \count($statements)] : '');
            }
            $post = $this->posting->reply($as($author), $topic, $body, $replyTo);
            // quotes take a sentence that really is in the post
            $texts[$post->getNumber()] = [isset($updates[$i]) ? explode("\n", $body)[0] : $statement, $author];
            $dates[] = [$post, \sprintf('-21 days +%d hours', $i * 4)];
            $likes = [0, 1, 0, 2, 1, 3, 0, 1][$i % 8] + (isset($updates[$i]) ? 4 : 0);
            $likers = array_values(array_filter($people, static fn (CommunityMember $m): bool => $m !== $author));
            foreach (\array_slice($random->shuffleArray($likers), 0, $likes) as $liker) {
                $this->posting->toggleLike($post, $liker);
            }
            $previous = $author;
        }
        $this->backdate($dates, [$topic]);

        return true;
    }

    /**
     * 100 more topics over all categories and the past months (topic lists with many pages, filters, top). Added once.
     *
     * @return bool whether the topics were created
     */
    private function createManyTopics(): bool
    {
        $settings = $this->em->getRepository(PublicSettings::class)->findOneBy(['slug' => 'sev-musterstadt']);
        if (null === $settings) {
            return false;
        }
        $org = $settings->getOrganization();
        $categories = [];
        foreach ($this->em->getRepository(CommunityCategory::class)->findBy(['organization' => $org]) as $category) {
            $categories[$category->getSlug()] = $category;
        }
        $marker = 'Schulbuchausleihe – wie macht ihr das?';
        if (!isset($categories['allgemein']) || null !== $this->em->getRepository(CommunityTopic::class)->findOneBy(['category' => array_values($categories), 'title' => $marker])) {
            return false;
        }
        $peopleIds = [];
        foreach ($this->em->getRepository(CommunityMember::class)->findBy(['organization' => $org, 'deletedAt' => null], ['id' => 'ASC']) as $member) {
            if ($member->isTrusted() && !$member->isSuspended()) {
                $peopleIds[] = $member->getId();
            }
        }
        if (\count($peopleIds) < 3 || null === $this->em->getRepository(CommunityMember::class)->findOneBy(['id' => $peopleIds, 'moderator' => true])) {
            return false;
        }
        $settingsId = $settings->getId();
        $categoryIds = array_map(static fn (CommunityCategory $c): ?int => $c->getId(), $categories);
        // the entity manager is cleared after every topic (otherwise every flush checks all earlier posts and memory runs out)
        /** @return array{PublicSettings, list<CommunityMember>, list<CommunityMember>, array<string, CommunityCategory>} */
        $load = function () use ($settingsId, $peopleIds, $categoryIds): array {
            $settings = $this->em->find(PublicSettings::class, $settingsId) ?? throw new \LogicException('Public settings gone.');
            $people = array_map(fn (?int $id): CommunityMember => $this->em->find(CommunityMember::class, $id) ?? throw new \LogicException('Member gone.'), $peopleIds);
            $categories = array_map(fn (?int $id): CommunityCategory => $this->em->find(CommunityCategory::class, $id) ?? throw new \LogicException('Category gone.'), $categoryIds);

            return [$settings, $people, array_values(array_filter($people, static fn (CommunityMember $m): bool => $m->isModerator())), $categories];
        };

        // subject => category slug (falls back to "allgemein" when the category does not exist)
        $subjects = [
            'Schulbuchausleihe' => 'allgemein', 'Klassenfahrt ins Ausland' => 'fragen', 'Elternbeiträge in der Kita' => 'allgemein',
            'Laufbus am Morgen' => 'schulweg', 'Fahrradprüfung in der 4. Klasse' => 'schulweg', 'Tempo 30 vor Schulen' => 'schulweg',
            'Elternabend online oder vor Ort' => 'fragen', 'Handyregeln an der Schule' => 'allgemein', 'Förderverein gründen' => 'fragen',
            'Schulessen und Bio-Anteil' => 'allgemein', 'Sanierung der Toiletten' => 'elternvertretungen', 'Ganztagsplätze für das nächste Jahr' => 'elternvertretungen',
            'Unterrichtsausfall im Winter' => 'allgemein', 'Übergang Kita – Grundschule' => 'fragen', 'Schulwegplan der Stadt' => 'schulweg',
            'Hitzefrei und Raumtemperaturen' => 'allgemein', 'Digitale Elternbriefe' => 'elternvertretungen', 'Läuse in der Klasse' => 'fragen',
            'Kosten für Arbeitshefte' => 'allgemein', 'Elterncafé am Freitag' => 'allgemein', 'Busverbindung zur Gesamtschule' => 'schulweg',
            'Wahl der Klassenelternvertretung' => 'fragen', 'Spielplatz auf dem Schulhof' => 'allgemein', 'Haushaltsmittel für Schulen' => 'elternvertretungen',
            'Termine für die Halbjahreszeugnisse' => 'ankuendigungen',
        ];
        $places = ['Grundschule Nord', 'Grundschule Süd', 'Gesamtschule Ost', 'Kita Sonnenschein', 'Gymnasium am Park'];
        $templates = ['%s – wie macht ihr das?', '%s: Wer hat Tipps?', '%s (%s)', 'Update: %s'];
        $openings = [
            'Bei uns an der %2$s ist gerade „%1$s“ ein großes Thema. Wie ist das bei euch geregelt?',
            'Ich wollte mal in die Runde fragen: Hat jemand Erfahrungen mit dem Thema „%1$s“? Bei uns an der %2$s gibt es dazu viele Fragen.',
            "Kurz zusammengefasst, was wir an der %2\$s zum Thema „%1\$s“ wissen:\n\n- Die Schulleitung ist informiert\n- Es gibt noch keine Lösung\n- Beim nächsten Elternabend soll es besprochen werden\n\nHabt ihr Ideen?",
            'Zum Thema „%1$s“ würde ich gern sammeln, was an anderen Schulen gut funktioniert. Die Stadtelternvertretung kann das dann gebündelt weitergeben.',
        ];
        $answers = [
            'Bei uns läuft das über den Förderverein, das klappt ganz gut.', 'Das haben wir letztes Jahr auch diskutiert – am Ende hat die Schulkonferenz entschieden.',
            'Gute Frage, das würde mich auch interessieren.', 'Wir haben dazu einen Brief an die Schulleitung geschrieben. Ich kann ihn gern teilen.',
            'Bei uns gibt es dafür eine feste Ansprechperson im Sekretariat.', 'Das hängt stark von der Schule ab, eine einheitliche Regel gibt es nicht.',
            'Danke fürs Zusammentragen! Ich nehme das mit in unsere nächste Sitzung.', 'Wir haben gute Erfahrungen damit gemacht, das früh im Schuljahr anzusprechen.',
            'Bei uns ist das leider immer noch ungeklärt.', 'Vielleicht kann die Stadtelternvertretung da mal beim Schulamt nachfragen?',
            'Das ist bei uns genauso, viele Eltern sind unzufrieden.', 'Ich schaue nach, wie wir das gemacht haben, und melde mich.',
        ];

        // fixed seed: the same topics on every run
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(100));
        $i = 0;
        foreach ($templates as $t => $template) {
            foreach ($subjects as $subject => $slug) {
                [$settings, $people, $moderators, $categories] = $load();
                $as = static fn (CommunityMember $m): Viewer => new Viewer($settings, $m, $m->isModerator());
                /** @var list<array{CommunityPost, string}> $dates */
                $dates = [];
                $category = $categories[$slug] ?? $categories['allgemein'];
                $place = $places[($i + $t) % \count($places)];
                $title = \sprintf($template, $subject, $place);
                $author = $category->isModeratorsOnly() ? $moderators[$i % \count($moderators)] : $people[$random->getInt(0, \count($people) - 1)];
                // spread from about ten months ago up to yesterday, oldest first
                $hoursAgo = 24 + (99 - $i) * 72 + $random->getInt(0, 40);
                $topic = (new CommunityTopic($category, $author))->setTitle($title);
                $dates[] = [$this->posting->createTopic($as($author), $topic, \sprintf($openings[$i % \count($openings)], $subject, $place)), \sprintf('-%d hours', $hoursAgo)];

                $replies = 0 === $i % 7 ? 0 : $random->getInt(1, 9);
                $at = $hoursAgo;
                for ($r = 1; $r <= $replies && $at > 2; ++$r) {
                    do {
                        $replier = $people[$random->getInt(0, \count($people) - 1)];
                    } while ($replier === $author && 1 === $r);
                    $at = max(1, $at - $random->getInt(1, 30));
                    $post = $this->posting->reply($as($replier), $topic, $answers[$random->getInt(0, \count($answers) - 1)], null);
                    $dates[] = [$post, \sprintf('-%d hours', $at)];
                    if (0 === $random->getInt(0, 2)) {
                        $this->posting->toggleLike($post, $author !== $replier ? $author : $people[0]);
                    }
                }
                $likers = array_values(array_filter($people, static fn (CommunityMember $m): bool => $m !== $author));
                foreach (\array_slice($random->shuffleArray($likers), 0, $random->getInt(0, 5)) as $liker) {
                    $this->posting->toggleLike($this->firstPost($topic), $liker);
                }
                if (0 === $i % 23) {
                    $topic->setClosed(true);
                    $this->em->flush();
                }
                $this->backdate($dates, [$topic]);
                $this->em->createQuery('UPDATE App\Entity\CommunityTopic t SET t.views = :views WHERE t.id = :id')
                    ->setParameter('views', 5 + $replies * $random->getInt(4, 25) + $random->getInt(0, 60))->setParameter('id', $topic->getId())->execute();
                $this->em->clear();
                $this->resetter->reset();
                ++$i;
            }
        }

        return true;
    }

    /** Forum-only people sign in with a link, like after the signup */
    private function forumUser(string $email, string $name): User
    {
        $user = $this->users->findOneByEmail($email) ?? (new User())->setEmail($email)->setName($name)->setPassword('');
        $this->em->persist($user->setVerified(true));

        return $user;
    }

    /** Existing profiles (joined while trying it out) stay as they are */
    private function forumMember(Organization $org, User $user, string $username, ?string $bio, int $trust = 1): CommunityMember
    {
        $member = $this->em->getRepository(CommunityMember::class)->findOneBy(['organization' => $org, 'user' => $user, 'deletedAt' => null]);
        if (null === $member) {
            $member = (new CommunityMember($org, $user))->setUsername($username)->setName($user->getName())->setBio($bio)->setTrustLevel($trust);
            $this->em->persist($member);
            // members since three weeks, before the first demo post
            (new \ReflectionProperty(CommunityMember::class, 'createdAt'))->setValue($member, new \DateTimeImmutable('-3 weeks'));
        }

        return $member;
    }

    /**
     * Spreads the posts over the past weeks (the entities stamp the current time) and updates the topic lists.
     *
     * @param list<array{CommunityPost, string}> $dates  post and relative date
     * @param list<CommunityTopic>               $topics
     */
    private function backdate(array $dates, array $topics): void
    {
        foreach ($dates as [$post, $when]) {
            $at = new \DateTimeImmutable($when);
            $this->em->createQuery('UPDATE App\Entity\CommunityPost p SET p.createdAt = :at WHERE p.id = :id')
                ->setParameter('at', $at)->setParameter('id', $post->getId())->execute();
            if ($post->isFirst()) {
                $this->em->createQuery('UPDATE App\Entity\CommunityTopic t SET t.createdAt = :at, t.lastPostAt = :at WHERE t.id = :id')
                    ->setParameter('at', $at)->setParameter('id', $post->getTopic()->getId())->execute();
            }
            $this->em->refresh($post);
        }
        foreach ($topics as $topic) {
            $this->em->refresh($topic);
            $this->posting->refresh($topic);
        }
        $this->em->flush();
    }

    private function firstPost(CommunityTopic $topic): CommunityPost
    {
        return $this->em->getRepository(CommunityPost::class)->findOneBy(['topic' => $topic, 'number' => 1]) ?? throw new \LogicException('Topic without first post.');
    }

    /**
     * Public page with contact form, a topic and a running survey with a few answers.
     *
     * @param list<Project> $projects
     */
    private function createPublicPage(Organization $org, MailAccount $account, User $user, User $colleague, array $projects): void
    {
        $settings = (new PublicSettings($org))->setSlug('sev-musterstadt')->setInfoEnabled(true)
            ->setIntro("Wir sind die **Stadtelternvertretung Musterstadt** und vertreten die Eltern aller Schulen und Kitas.\n\nSchreib uns, mach bei Umfragen mit oder komm zu unseren Veranstaltungen.")
            ->setContactEnabled(true)->setContactAccount($account)->setTopicsEnabled(true)
            ->setSurveysEnabled(true)->setEventsEnabled(true)->setSubscribeEnabled(true);
        $settings->addTopic((new PublicTopic($settings))->setName('Schulweg')->setProject($projects[0])->setAssignee($colleague));
        $settings->addTopic((new PublicTopic($settings))->setName('Veranstaltungen')->setProject($projects[1])->setAssignee($user));
        $settings->addTopic((new PublicTopic($settings))->setName('Sonstiges'));
        $this->em->persist($settings);

        $survey = (new Survey($org, $user))->setTitle('Wie kommt Ihr Kind zur Schule?')
            ->setDescription('Eine kurze Umfrage zur Schulwegsicherheit. Dauert keine zwei Minuten.')->setAnonymous(true)->setListed(true);
        $questions = [
            (new SurveyQuestion($survey))->setType(SurveyQuestionType::Single)->setLabel('Wie kommt Ihr Kind meistens zur Schule?')
                ->setOptionsText("Zu Fuß\nFahrrad\nBus/Bahn\nAuto")->setRequired(true),
            (new SurveyQuestion($survey))->setType(SurveyQuestionType::Multiple)->setLabel('Wo sehen Sie Gefahrenstellen?')
                ->setOptionsText("Kreuzungen\nFehlende Zebrastreifen\nElterntaxis\nBaustellen"),
            (new SurveyQuestion($survey))->setType(SurveyQuestionType::Scale)->setLabel('Wie sicher ist der Schulweg insgesamt? (1 = unsicher, 5 = sehr sicher)')->setRequired(true),
            (new SurveyQuestion($survey))->setType(SurveyQuestionType::Text)->setLabel('Was sollten wir ansprechen?'),
        ];
        foreach ($questions as $question) {
            $survey->addQuestion($question);
        }
        $survey->start();
        $this->em->persist($survey);
        $this->em->flush();

        [$way, $danger, $scale, $text] = array_map(static fn (SurveyQuestion $q): int => (int) $q->getId(), $questions);
        foreach ([
            ['Zu Fuß', ['Kreuzungen', 'Elterntaxis'], 2, 'Die Ampel an der Hauptstraße ist viel zu kurz grün.'],
            ['Fahrrad', ['Baustellen'], 3, ''],
            ['Auto', ['Elterntaxis'], 4, ''],
            ['Zu Fuß', ['Fehlende Zebrastreifen', 'Kreuzungen'], 2, 'Bitte einen Zebrastreifen an der Grundschule Nord!'],
        ] as [$a, $b, $c, $d]) {
            $this->em->persist(new SurveyResponse($survey, [$way => $a, $danger => $b, $scale => $c, $text => $d]));
        }
    }

    /**
     * Signature for Dana, a few text snippets and an unfinished draft.
     */
    private function createWritingAids(Organization $org, MailAccount $account, User $user, User $colleague): void
    {
        $signature = "Dana Demo\nVorsitz · SEV Musterstadt\nhttps://sev.example.org";
        $this->em->persist((new Signature($user, $account))->setBody($signature));
        $this->em->persist((new Signature($colleague, $account))->setBody("Kim Kollegin\nSchriftführung · SEV Musterstadt"));
        foreach ([
            'Eingangsbestätigung' => 'vielen Dank für Ihre Nachricht. Wir haben sie erhalten und melden uns, sobald wir uns im Vorstand abgestimmt haben.',
            'Einladung Sitzung' => "hiermit laden wir herzlich zur nächsten Sitzung der Stadtelternvertretung ein.\n\n- **Ort:** Rathaus, Raum 2\n- **Beginn:** 19:00 Uhr\n\nDie Tagesordnung folgt gesondert.",
            'Datenschutzhinweis' => '_Ihre Angaben verwenden wir ausschließlich für die Arbeit der Stadtelternvertretung und geben sie nicht an Dritte weiter._',
        ] as $title => $body) {
            $this->em->persist((new TextSnippet($org))->setTitle($title)->setBody($body));
        }

        $draft = new ComposeData();
        $draft->account = $account;
        $draft->to = 'Schulamt Musterstadt <info@schulamt.example.org>';
        $draft->subject = 'Termin Gesamtelternbeirat';
        $draft->body = "Sehr geehrte Damen und Herren,\n\n\n\n-- \n".$signature."\n";
        $this->em->persist((new Draft($user, $account))->apply($draft));
    }

    /**
     * Knowledge base: a few nested pages, one of them edited twice.
     */
    /** Kitas with their representatives: one up to date, one to check, one without deputy, one without anyone. */
    private function createFacilities(Organization $org, User $user): void
    {
        $person = fn (string $first, string $last, string $email, string $company, string $position): Contact => (new Contact($user))
            ->setFirstName($first)->setLastName($last)->setEmail($email)->setCompany($company)->setPosition($position)->setOrganization($org);
        foreach ([
            ['Kita Sonnenschein', 'Kita-001', 'Stadt Musterstadt', 'Nord', 'Lindenweg 4', 'sonnenschein@kita.example.org', [['Miriam', 'Koch', 'm.koch@example.org'], ['Tobias', 'Wolf', 't.wolf@example.org']], '-2 months'],
            ['Kita Regenbogen', 'Kita-002', 'Elternverein Regenbogen e. V.', 'Nord', 'Am Anger 12', 'info@regenbogen.example.org', [['Sandra', 'Neumann', 'sandra.neumann@example.org'], ['Ali', 'Yilmaz', 'ali.yilmaz@example.org']], '-14 months'],
            ['Hort am Park', 'Hort-007', 'Stadt Musterstadt', 'Süd', 'Parkstraße 1', 'hort-park@example.org', [['Lena', 'Hoffmann', 'lena.hoffmann@example.org']], '-5 months'],
            ['Kita Pusteblume', 'Kita-014', 'Diakonie Musterstadt', 'Süd', 'Blumenstraße 9', 'pusteblume@diakonie.example.org', [], null],
        ] as [$name, $number, $carrier, $district, $street, $email, $people, $reported]) {
            $facility = (new Facility($org))->setName($name)->setNumber($number)->setCarrier($carrier)->setDistrict($district)
                ->setStreet($street)->setPostalCode('12345')->setCity('Musterstadt')->setEmail($email);
            foreach ($people as $i => [$first, $last, $address]) {
                $role = 0 === $i ? FacilityRole::Representative : FacilityRole::Deputy;
                $contact = $person($first, $last, $address, $name, 0 === $i ? 'Vertretung' : 'Stellvertretung');
                $this->em->persist($contact);
                $facility->setPerson($role, $contact);
            }
            $facility->setReportedOn(null === $reported ? null : new \DateTimeImmutable($reported));
            $this->em->persist($facility);
        }
    }

    private function createWiki(Organization $org, User $user, User $colleague): void
    {
        $page = function (string $title, string $body, User $author, ?WikiPage $parent = null) use ($org): WikiPage {
            $page = (new WikiPage($org))->setTitle($title)->setBody($body)->setParent($parent);
            $this->em->persist($page);
            $this->em->persist($page->record($author));

            return $page;
        };
        $basics = $page('Grundlagen', "Was die Stadtelternvertretung macht und wie wir arbeiten.\n\n- Sitzungen alle zwei Wochen\n- Beschlüsse stehen in der **Beschlussliste**", $user);
        $page('Geschäftsordnung', "## Sitzungen\n\nDie Einladung geht mindestens **7 Tage** vorher raus.\n\n## Beschlüsse\n\nBeschlussfähig sind wir, wenn die Hälfte der Stimmberechtigten anwesend ist.", $user, $basics);
        $contacts = $page('Ansprechpartner', "- Schulamt: info@schulamt.example.org\n- Elternbeirat GS Nord: Eva Elternteil", $colleague, $basics);
        $contacts->setBody($contacts->getBody()."\n- Stadtverwaltung, Verkehrsplanung: Zimmer 214");
        $this->em->persist($contacts->record($user));
        $howto = $page('Anleitungen', 'Schritt-für-Schritt-Hilfen für wiederkehrende Aufgaben.', $colleague);
        $page('Protokoll schreiben', "1. Vorlage aus *Dateien → Protokolle* nehmen\n2. Beschlüsse mit Nummer festhalten\n3. Protokoll zur Freigabe in der Sitzung hochladen", $colleague, $howto);
        $page('Übergabe bei Amtswechsel', "Unter *Organisationen → Übergabe* gehen offene Nachrichten, Aufgaben und Projekte an die Nachfolge.\n\nDanach Amtszeit beenden.", $user, $howto);
    }

    /**
     * A minutes file with an older version, a share link and remembered entries.
     */
    private function createFiles(Folder $folder, User $user, User $colleague, Message $note, ForumTopic $topic): void
    {
        $draft = "# Protokoll Elternabend\n\n- Begrüßung\n- Schulwege\n";
        $final = $draft."- Termine für das neue Schuljahr\n\nProtokoll: Kim\n";
        $file = new StoredFile($folder, 'Protokoll-Elternabend.md', 'text/markdown', \strlen($draft), $this->files->store($draft), $colleague);
        $file->replaceWith('Protokoll-Elternabend.md', 'text/markdown', \strlen($final), $this->files->store($final), $user);
        $this->em->persist($file);
        $this->em->persist(new FileShare($file, $user, 7));
        $this->em->persist(ShelfItem::for($user, $file));
        $this->em->persist(ShelfItem::for($user, $note));
        $this->em->persist(ShelfItem::for($user, $topic));
    }

    /** @param list<Project> $projects */
    private function createMeetings(Organization $org, User $user, User $colleague, User $guest, array $projects): void
    {
        $past = (new Meeting($org, $user))->setTitle('Vollversammlung September')->setLocation('Rathaus, Sitzungssaal')
            ->setStartsAt(new \DateTimeImmutable('-3 weeks 19:00'))->setMinuteTaker($colleague)
            ->setMinutesNotes('Beginn 19:05 Uhr, Ende 20:50 Uhr.');
        $items = [];
        foreach ([
            ['Begrüßung und Genehmigung der Tagesordnung', 5, $user, null, 'Tagesordnung einstimmig genehmigt.'],
            ['Schulwegsicherheit: Zebrastreifen Grundschule Nord', 30, $colleague, $projects[0], 'Die Stadt prüft den Standort, eine Ortsbegehung ist geplant.'],
            ['Planung Elternabend Herbst', 20, $user, $projects[1], 'Termin und Aula stehen fest.'],
            ['Verschiedenes', 10, null, null, null],
        ] as [$title, $minutes, $responsible, $project, $notes]) {
            $past->addAgendaItem($items[] = $item = (new AgendaItem($past))->setTitle($title)->setDurationMinutes($minutes)
                ->setResponsible($responsible)->setMinutes($notes));
            if (null !== $project) {
                $item->setDescription('Projekt: '.$project->getName());
            }
        }
        $past->addAttendance(new Attendance($past, $user));
        $past->addAttendance(new Attendance($past, $colleague));
        $past->addAttendance(new Attendance($past, $guest, AttendanceStatus::Excused));
        $past->markInvited()->markHeld()->approveMinutes($user);
        $this->em->persist($past);
        $this->meetings->syncCalendar($past);

        $year = (int) $past->getStartsAt()->format('Y');
        $this->em->persist((new Resolution($org, $user))->setNumber($year.'/1')->setAgendaItem($items[1])->setProject($projects[0])
            ->setTitle('Antrag auf Zebrastreifen')->setDecidedOn($past->getStartsAt())->setAdopted(true)->setPublic(true)
            ->setText('Die SEV beantragt bei der Stadt einen Zebrastreifen vor der **Grundschule Nord**.')
            ->setVotesYes(2)->setVotesNo(0)->setVotesAbstain(0));
        $this->em->persist((new Resolution($org, $user))->setNumber($year.'/2')->setAgendaItem($items[2])->setProject($projects[1])
            ->setTitle('Budget Elternabend')->setDecidedOn($past->getStartsAt())->setAdopted(true)
            ->setText('Für Getränke und Material werden bis zu 150 Euro freigegeben.'));
        $this->em->persist((new CalendarItem($user))->setTitle('Ortsbegehung mit der Stadt vereinbaren')->setType(CalendarItemType::Task)
            ->setOrganization($org)->setProject($projects[0])->setAgendaItem($items[1])->setStartsAt(null)->addAssignee($colleague));

        $next = (new Meeting($org, $user))->setTitle('Vollversammlung Oktober')->setLocation('Rathaus, Sitzungssaal')
            ->setVideoUrl('https://meet.example.org/sev')->setStartsAt(new \DateTimeImmutable('+10 days 19:00'))->setMinuteTaker($user)
            ->setGuestEmails('info@schulamt.example.org');
        foreach ([['Begrüßung', 5, $user], ['Bericht Ortsbegehung', 15, $colleague], ['Rückblick Elternabend', 15, $user], ['Verschiedenes', 10, null]] as [$title, $minutes, $responsible]) {
            $next->addAgendaItem((new AgendaItem($next))->setTitle($title)->setDurationMinutes($minutes)->setResponsible($responsible));
        }
        $next->addAgendaItem((new AgendaItem($next))->setTitle('Schulobst-Programm')->setDescription('Können wir uns dafür einsetzen?')->propose($colleague));
        $this->em->persist($next);
        $this->meetings->syncCalendar($next);
    }

    /** @param list<Project> $projects */
    private function createPolls(Organization $org, User $user, User $colleague, ForumTopic $topic, array $projects): void
    {
        /**
         * @param list<string>                   $labels
         * @param array<string, array<int, int>> $votes  voter email => [option index => answer]
         */
        $poll = function (Poll $poll, array $labels, array $votes = [], array $slots = []) use ($user, $colleague): Poll {
            foreach ($labels as $i => $label) {
                $option = new PollOption($poll)->setLabel($label);
                if (isset($slots[$i])) {
                    $option->setPeriod($slots[$i], $slots[$i]->modify('+2 hours'));
                }
                $poll->addOption($option);
            }
            foreach ([$user, $colleague] as $voter) {
                if (!isset($votes[$voter->getEmail()])) {
                    continue;
                }
                $poll->addBallot($ballot = new PollBallot($poll, $voter));
                foreach ($votes[$voter->getEmail()] as $index => $value) {
                    $option = $poll->getOptions()[$index];
                    $option->addAnswer(new PollAnswer($option, $poll->isSecret() ? null : $ballot, $value));
                }
            }
            $this->em->persist($poll);

            return $poll;
        };

        $poll(new Poll($org, $colleague)->setTitle('Beitritt zum Bündnis „Sicherer Schulweg“')->setCircular(true)->setVotingOnly(true)
            ->setDescription('Die SEV tritt dem stadtweiten Bündnis bei und benennt eine Ansprechperson.')
            ->setProject($projects[0])->setDeadline(new \DateTimeImmutable('+5 days 18:00')),
            ['Ja', 'Nein', 'Enthaltung'], ['kim@rokoso.test' => [0 => PollAnswer::YES]]);
        $poll(new Poll($org, $user)->setTitle('Welche Themen für den Elternabend?')->setKind(PollKind::Choice)->setMultiple(true)
            ->setTopic($topic)->setProject($projects[1])->setDeadline(new \DateTimeImmutable('+2 weeks 20:00')),
            ['Schulwegsicherheit', 'Ganztag', 'Digitalisierung', 'Schulobst'],
            ['demo@rokoso.test' => [0 => PollAnswer::YES, 1 => PollAnswer::YES], 'kim@rokoso.test' => [0 => PollAnswer::YES, 2 => PollAnswer::YES]]);
        $slots = [new \DateTimeImmutable('+8 days 10:00'), new \DateTimeImmutable('+9 days 15:00'), new \DateTimeImmutable('+12 days 10:00')];
        $poll(new Poll($org, $colleague)->setTitle('Ortsbegehung mit der Stadt')->setKind(PollKind::Schedule)->setProject($projects[0]),
            array_map(static fn (\DateTimeImmutable $d): string => $d->format('d.m.Y H:i'), $slots),
            ['kim@rokoso.test' => [0 => PollAnswer::YES, 1 => PollAnswer::MAYBE, 2 => PollAnswer::YES]], $slots);
        $poll(new Poll($org, $user)->setTitle('Delegierte für den Landeselternrat')->setKind(PollKind::Choice)->setSecret(true)->close(),
            ['Dana Demo', 'Kim Kollegin'], ['demo@rokoso.test' => [1 => PollAnswer::YES], 'kim@rokoso.test' => [0 => PollAnswer::YES]]);
    }
}
