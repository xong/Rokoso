<?php

declare(strict_types=1);

namespace App\Twig;

use App\Community\CommunityNotifier;
use App\Entity\CommunityCategory;
use App\Entity\CommunityMessage;
use App\Entity\CommunityPost;
use App\Entity\CommunityTopic;
use App\Entity\Organization;
use App\Entity\Project;
use App\Repository\CommunityMemberRepository;
use App\Repository\CommunityPostRepository;
use App\Repository\PublicSettingsRepository;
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
        private PublicSettingsRepository $settings,
    ) {
    }

    /** Address of a forum topic from outside the forum (polls, tasks, projects link to internal topics). */
    #[AsTwigFunction('community_topic_url')]
    public function topicUrl(CommunityTopic $topic): string
    {
        return $this->urls->generate('community_topic', ['slug' => (string) $this->settings->forOrganization($topic->getOrganization())->getSlug(), 'id' => $topic->getId()]);
    }

    /**
     * New internal topic where the internal forum of the organization was taken over to (project page), else null.
     */
    #[AsTwigFunction('community_new_internal_topic_url')]
    public function newInternalTopicUrl(Organization $organization, ?Project $project = null): ?string
    {
        $slug = null === $organization->getForumMergedAt() ? null : $this->settings->forOrganization($organization)->getSlug();

        return null === $slug ? null : $this->urls->generate('community_new_topic', ['slug' => $slug, 'intern' => 1] + (null === $project ? [] : ['projekt' => $project->getId()]));
    }

    #[AsTwigFilter('community_body', isSafe: ['html'])]
    public function body(CommunityPost $post, string $slug): string
    {
        return $this->render($post->getBody(), $post->getTopic()->getOrganization(), $slug);
    }

    /** Markdown of a private message, like a post */
    #[AsTwigFilter('community_message', isSafe: ['html'])]
    public function message(CommunityMessage $message, string $slug): string
    {
        return $this->render($message->getBody(), $message->getConversation()->getOrganization(), $slug);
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

    /** Text with the search words marked (escaped HTML). */
    #[AsTwigFilter('community_highlight', isSafe: ['html'])]
    public function highlight(string $text, string $query): string
    {
        $words = CommunityPostRepository::searchWords($query);
        if ([] === $words) {
            return htmlspecialchars($text, \ENT_QUOTES);
        }
        $pattern = '/('.implode('|', array_map(static fn (string $w): string => preg_quote($w, '/'), $words)).')/iu';
        $parts = preg_split($pattern, $text, -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $html = '';
        foreach ($parts as $i => $part) {
            $part = htmlspecialchars($part, \ENT_QUOTES);
            $html .= 1 === $i % 2 ? '<mark class="community-mark">'.$part.'</mark>' : $part;
        }

        return $html;
    }

    /** Search result: the part of the post around the first hit, with the words marked (like Discourse). */
    #[AsTwigFilter('community_snippet', isSafe: ['html'])]
    public function snippet(CommunityPost $post, string $query, int $length = 220): string
    {
        $text = $post->getExcerpt(\PHP_INT_MAX);
        $first = null;
        foreach (CommunityPostRepository::searchWords($query) as $word) {
            $position = mb_stripos($text, $word);
            if (false !== $position && (null === $first || $position < $first)) {
                $first = $position;
            }
        }
        $start = 0;
        if (null !== $first && $first > 60) {
            // begin at a word boundary a bit before the hit
            $start = $first - 60;
            $space = mb_strpos($text, ' ', $start);
            $start = false !== $space && $space < $first ? $space + 1 : $start;
        }
        $snippet = mb_substr($text, $start, $length);

        return (0 < $start ? '…' : '').$this->highlight($snippet, $query).($start + $length < mb_strlen($text) ? '…' : '');
    }

    /** Steady colour per user name (avatar with initials). */
    #[AsTwigFunction('community_color')]
    public function color(string $name): string
    {
        return CommunityCategory::COLORS[crc32($name) % \count(CommunityCategory::COLORS)];
    }
}
