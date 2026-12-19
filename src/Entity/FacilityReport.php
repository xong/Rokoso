<?php

declare(strict_types=1);

namespace App\Entity;

use App\Facility\FacilityPerson;
use App\Repository\FacilityReportRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Election result reported by a facility (or its carrier) on the public page: representative and deputy with
 * contact details. Waits for an admin who takes it over onto the seats of the facility or discards it.
 */
#[ORM\Entity(repositoryClass: FacilityReportRepository::class)]
#[ORM\Index(columns: ['processed_at'])]
class FacilityReport
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var array{firstName: ?string, lastName: ?string, email: ?string, phone: ?string} */
    #[ORM\Column(type: Types::JSON)]
    private array $representative;

    /** @var array{firstName: ?string, lastName: ?string, email: ?string, phone: ?string}|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $deputy = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $electedOn;

    #[ORM\Column(length: 120)]
    private string $reporterName;

    #[ORM\Column(length: 180)]
    private string $reporterEmail;

    #[ORM\Column(length: 1000, nullable: true)]
    private ?string $note = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Taken over or discarded */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    #[ORM\Column]
    private bool $accepted = false;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Facility $facility,
        FacilityPerson $representative,
        ?FacilityPerson $deputy,
        \DateTimeImmutable $electedOn,
        string $reporterName,
        string $reporterEmail,
        ?string $note = null,
    ) {
        $this->representative = self::store($representative);
        $this->deputy = null === $deputy ? null : self::store($deputy);
        $this->electedOn = $electedOn;
        $this->reporterName = mb_substr(trim($reporterName), 0, 120);
        $this->reporterEmail = mb_strtolower(trim($reporterEmail));
        $this->note = null === $note || '' === trim($note) ? null : mb_substr(trim($note), 0, 1000);
        $this->createdAt = new \DateTimeImmutable();
    }

    /** @return array{firstName: ?string, lastName: ?string, email: ?string, phone: ?string} */
    private static function store(FacilityPerson $person): array
    {
        return ['firstName' => $person->firstName, 'lastName' => $person->lastName, 'email' => $person->email, 'phone' => $person->phone];
    }

    /** @param array{firstName: ?string, lastName: ?string, email: ?string, phone: ?string} $data */
    private function person(array $data): FacilityPerson
    {
        $person = new FacilityPerson();
        $person->firstName = $data['firstName'];
        $person->lastName = $data['lastName'];
        $person->email = $data['email'];
        $person->phone = $data['phone'];
        $person->reportedOn = $this->electedOn;

        return $person;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFacility(): Facility
    {
        return $this->facility;
    }

    public function getRepresentative(): FacilityPerson
    {
        return $this->person($this->representative);
    }

    public function getDeputy(): ?FacilityPerson
    {
        return null === $this->deputy ? null : $this->person($this->deputy);
    }

    public function getElectedOn(): \DateTimeImmutable
    {
        return $this->electedOn;
    }

    public function getReporterName(): string
    {
        return $this->reporterName;
    }

    public function getReporterEmail(): string
    {
        return $this->reporterEmail;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getProcessedAt(): ?\DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function isAccepted(): bool
    {
        return $this->accepted;
    }

    public function process(bool $accepted): static
    {
        $this->processedAt = new \DateTimeImmutable();
        $this->accepted = $accepted;

        return $this;
    }
}
