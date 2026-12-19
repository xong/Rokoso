<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CommunityAccess;
use App\Repository\CommunityCategoryRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Category of the public forum of an organization; readable by everyone or only by forum members.
 */
#[ORM\Entity(repositoryClass: CommunityCategoryRepository::class)]
#[ORM\UniqueConstraint(name: 'community_category_slug', columns: ['organization_id', 'slug'])]
#[UniqueEntity(fields: ['organization', 'slug'], message: 'community.category.slug_taken', errorPath: 'slug')]
class CommunityCategory
{
    public const array COLORS = ['#417230', '#0f766e', '#1d4ed8', '#7c3aed', '#be185d', '#b91c1c', '#c2410c', '#a16207', '#475569'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private string $name = '';

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    #[Assert\Regex('/^[a-z0-9]+(-[a-z0-9]+)*$/', message: 'community.category.slug_invalid')]
    private string $slug = '';

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $description = null;

    #[ORM\Column(length: 7)]
    #[Assert\Choice(choices: self::COLORS)]
    private string $color = self::COLORS[0];

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column(length: 20, enumType: CommunityAccess::class)]
    private CommunityAccess $access = CommunityAccess::Public;

    /** Only the moderation opens topics (announcements); everyone may answer */
    #[ORM\Column]
    private bool $moderatorsOnly = false;

    /** The author of a topic (and the moderation) can mark an answer as the solution */
    #[ORM\Column]
    private bool $solutions = false;

    #[ORM\Column]
    private int $topicCount = 0;

    /** Area of the former internal forum this category was taken over from (old links redirect here) */
    #[ORM\Column(nullable: true, unique: true)]
    private ?int $legacyBoardId = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Organization $organization,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLegacyBoardId(): ?int
    {
        return $this->legacyBoardId;
    }

    public function setLegacyBoardId(?int $legacyBoardId): static
    {
        $this->legacyBoardId = $legacyBoardId;

        return $this;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = trim((string) $name);

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): static
    {
        $this->slug = mb_strtolower(trim((string) $slug));

        return $this;
    }

    /** URL part from a name: lower case, umlauts transcribed, everything else a hyphen. */
    public static function slugify(string $name): string
    {
        $slug = strtr(mb_strtolower($name), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $slug), '-');

        return '' === $slug ? 'kategorie' : mb_substr($slug, 0, 60);
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = null === $description || '' === trim($description) ? null : trim($description);

        return $this;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function setColor(?string $color): static
    {
        $this->color = $color ?? self::COLORS[0];

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getAccess(): CommunityAccess
    {
        return $this->access;
    }

    public function setAccess(CommunityAccess $access): static
    {
        $this->access = $access;

        return $this;
    }

    public function isPublic(): bool
    {
        return CommunityAccess::Public === $this->access;
    }

    public function isModeratorsOnly(): bool
    {
        return $this->moderatorsOnly;
    }

    public function setModeratorsOnly(bool $moderatorsOnly): static
    {
        $this->moderatorsOnly = $moderatorsOnly;

        return $this;
    }

    public function hasSolutions(): bool
    {
        return $this->solutions;
    }

    public function setSolutions(bool $solutions): static
    {
        $this->solutions = $solutions;

        return $this;
    }

    public function getTopicCount(): int
    {
        return $this->topicCount;
    }

    public function setTopicCount(int $topicCount): static
    {
        $this->topicCount = max(0, $topicCount);

        return $this;
    }
}
