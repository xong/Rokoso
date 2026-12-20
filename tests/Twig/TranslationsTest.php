<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Locale\Locales;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Yaml\Yaml;

/**
 * Texts of the pages for parents in every offered language: the same keys as English, every key exists in German,
 * the same placeholders, and plural forms that work for the language's plural rules.
 */
final class TranslationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function files(): iterable
    {
        foreach (array_keys(Locales::SUPPORTED) as $locale) {
            if (Locales::APP === $locale) {
                continue;
            }
            foreach (['messages', 'validators', 'security'] as $domain) {
                yield $domain.'.'.$locale => [$domain, $locale];
            }
        }
    }

    #[DataProvider('files')]
    public function testTranslationMatchesGerman(string $domain, string $locale): void
    {
        $dir = \dirname(__DIR__, 2).'/translations/';
        $german = self::flatten(Yaml::parseFile($dir.$domain.'.de.yaml'));
        $english = self::flatten(Yaml::parseFile($dir.$domain.'.en.yaml'));
        $texts = self::flatten(Yaml::parseFile($dir.$domain.'.'.$locale.'.yaml'));
        self::assertNotEmpty($texts);
        self::assertSame([], array_values(array_diff(array_keys($english), array_keys($texts))), 'Missing in '.$locale);
        self::assertSame([], array_values(array_diff(array_keys($texts), array_keys($english))), 'Not in English: '.$locale);

        $translator = new Translator($locale);
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', $texts, $locale, $domain);
        $reference = new Translator('de');
        $reference->addLoader('array', new ArrayLoader());
        $reference->addResource('array', $german, 'de', $domain);
        foreach ($texts as $key => $text) {
            self::assertArrayHasKey($key, $german, $key.' is missing in German');
            preg_match_all('/%\w+%/', $german[$key], $expected);
            preg_match_all('/%\w+%/', $text, $actual);
            self::assertEqualsCanonicalizing(array_values(array_unique($expected[0])), array_values(array_unique($actual[0])), 'Placeholders of '.$key.' ('.$locale.')');
            if ('en' === $locale) {
                self::assertSame(substr_count($german[$key], '|'), substr_count($text, '|'), 'Plural forms of '.$key);
            }
            if (str_contains($german[$key], '|')) {
                // every count must find its form (Arabic has six, Slavic languages three …)
                foreach ([0, 1, 2, 3, 4, 5, 11, 12, 21, 22, 25, 100, 101, 102, 111] as $count) {
                    try {
                        $reference->trans($key, ['%count%' => $count], $domain, 'de');
                    } catch (\InvalidArgumentException) {
                        continue; // not meant for this count in German either (e.g. no form for 0)
                    }
                    $result = $translator->trans($key, ['%count%' => $count], $domain, $locale);
                    self::assertStringNotContainsString('|', $result, $key.' ('.$locale.', '.$count.')');
                    self::assertStringNotContainsString('%count%', $result, $key.' ('.$locale.', '.$count.')');
                }
            }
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
