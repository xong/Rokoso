<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * English texts of the pages for parents: every key exists in German, with the same placeholders and plural forms.
 */
final class TranslationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function domains(): iterable
    {
        foreach (['messages', 'validators', 'security'] as $domain) {
            yield $domain => [$domain];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('domains')]
    public function testEnglishMatchesGerman(string $domain): void
    {
        $dir = \dirname(__DIR__, 2).'/translations/';
        $german = self::flatten(Yaml::parseFile($dir.$domain.'.de.yaml'));
        $english = self::flatten(Yaml::parseFile($dir.$domain.'.en.yaml'));
        self::assertNotEmpty($english);
        foreach ($english as $key => $text) {
            self::assertArrayHasKey($key, $german, $key.' is missing in German');
            preg_match_all('/%\w+%/', $german[$key], $expected);
            preg_match_all('/%\w+%/', $text, $actual);
            self::assertEqualsCanonicalizing(array_values(array_unique($expected[0])), array_values(array_unique($actual[0])), 'Placeholders of '.$key);
            self::assertSame(substr_count($german[$key], '|'), substr_count($text, '|'), 'Plural forms of '.$key);
        }
    }

    /**
     * @param array<mixed> $tree
     *
     * @return array<string, string>
     */
    private static function flatten(array $tree, string $prefix = ''): array
    {
        $flat = [];
        foreach ($tree as $key => $value) {
            if (\is_array($value)) {
                $flat += self::flatten($value, $prefix.$key.'.');
            } else {
                $flat[$prefix.$key] = (string) $value;
            }
        }

        return $flat;
    }
}
