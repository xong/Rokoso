<?php

declare(strict_types=1);

namespace App\Twig;

use App\Community\CommunityNotifier;
use App\Entity\CommunityCategory;
use App\Entity\CommunityPost;
use App\Entity\Organization;
use App\Repository\CommunityMemberRepository;
use App\Service\MarkdownRenderer;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Public forum: posts as Markdown with linked @-mentions (only existing user names, never inside code),
 * colours for avatars without picture.
 */
final readonly class CommunityExtension
{
    public function __construct(
        private MarkdownRenderer $renderer,
        private CommunityMemberRepository $members,
        private UrlGeneratorInterface $urls,
    ) {
    }

    #[AsTwigFilter('community_body', isSafe: ['html'])]
    public function body(CommunityPost $post, string $slug): string
    {
        return $this->render($post->getBody(), $post->getTopic()->getOrganization(), $slug);
    }

    /** Markdown of a post (also unsaved text for the preview) with linked mentions. */
    public function render(string $body, Organization $organization, string $slug): string
    {
        [$mentioned] = CommunityNotifier::names($body);
        $known = [];
        foreach ($this->members->findByUsernames($organization, $mentioned) as $member) {
            $known[$member->getUsername()] = $this->urls->generate('community_user', ['slug' => $slug, 'username' => $member->getUsername()]);
        }
        if ([] !== $known) {
            // code blocks and inline code stay as they are
            $parts = preg_split('/(```.*?```|`[^`\n]*`)/s', $body, -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [$body];
            foreach ($parts as $i => $part) {
                if (0 === $i % 2) {
                    $parts[$i] = (string) preg_replace_callback(CommunityNotifier::MENTION, static function (array $match) use ($known): string {
                        $url = $known[mb_strtolower($match[1])] ?? null;

                        return null === $url ? $match[0] : '['.$match[0].']('.$url.')';
                    }, $part);
                }
            }
            $body = implode('', $parts);
        }

        return $this->renderer->renderWithBreaks($body);
    }

    /** Steady colour per user name (avatar with initials). */
    #[AsTwigFunction('community_color')]
    public function color(string $name): string
    {
        return CommunityCategory::COLORS[crc32($name) % \count(CommunityCategory::COLORS)];
    }
}
