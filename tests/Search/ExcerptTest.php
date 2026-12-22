<?php

declare(strict_types=1);

namespace App\Tests\Search;

use App\Entity\Message;
use App\Search\Excerpt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Running text for teasers and search results: no Markdown, but nothing of the text itself lost.
 */
final class ExcerptTest extends TestCase
{
    #[DataProvider('markdown')]
    public function testMarkdownIsReducedToItsText(string $markdown, string $expected): void
    {
        self::assertSame($expected, Excerpt::plain($markdown));
    }

    /** @return iterable<string, array{string, string}> */
    public static function markdown(): iterable
    {
        yield 'emphasis' => ['**Wichtig:** bitte *bis Freitag* _melden_, ~~alt~~ `code` ***beides***', 'Wichtig: bitte bis Freitag melden, alt code beides'];
        yield 'emphasis with spaces of other mail programs' => ['** Einladung ** zur Sitzung', 'Einladung zur Sitzung'];
        yield 'emphasis across a line break' => ["*über zwei\nZeilen* hinweg", 'über zwei Zeilen hinweg'];
        yield 'links and images' => ["[Zur Anmeldung](https://example.org/a_(b)?c=1 \"Titel\") ![Logo](https://example.org/l.png)\n<https://example.org/x>", 'Zur Anmeldung Logo https://example.org/x'];
        yield 'linked image' => ['[![Logo](https://example.org/l.png)](https://example.org) Hallo', 'Logo Hallo'];
        yield 'headings, quotes, bullets' => ["## Tagesordnung\r\n> Zitat\r\n> > tiefer\r\n- eins\r\n* zwei", 'Tagesordnung Zitat tiefer eins zwei'];
        yield 'rules and underlined headings' => ["Einladung\n=========\nText\n\n---\n\n* * *\nEnde", 'Einladung Text Ende'];
        yield 'code block' => ["```php\necho 1;\n```\nDanach", 'echo 1; Danach'];
        yield 'escapes and empty paragraphs of the editor' => ["5 \\* 3 \\[ca.\\]\n\n&nbsp;\n\nkein \\_kursiv\\_", '5 * 3 [ca.] kein _kursiv_'];
    }

    #[DataProvider('plainText')]
    public function testPlainTextStays(string $text): void
    {
        self::assertSame($text, Excerpt::plain($text));
    }

    /** @return iterable<string, array{string}> */
    public static function plainText(): iterable
    {
        yield 'date at the beginning' => ['24. Dezember bis 2. Januar geschlossen'];
        yield 'gender star' => ['Liebe Schüler*innen und Pädagog*innen'];
        yield 'names with underscore' => ['max_m und eva_o_b, Datei plan_2027_neu.pdf'];
        yield 'calculation and footnote' => ['5 * 3 * 2 = 30, *zzgl. Porto'];
        yield 'brackets, hash, phone' => ['[Extern] siehe [1], #Schulweg, +49 345 123, -5 Grad'];
        yield 'blank to fill in' => ['Name: ____ Klasse: ____'];
    }

    public function testMessageSnippet(): void
    {
        $message = (new Message())->setBody("Hallo **zusammen**,\n\n- [Protokoll](https://example.org/p) anbei");
        self::assertSame('Hallo zusammen, Protokoll anbei', $message->getSnippet());
        self::assertSame("Hallo **zusammen**,\n\n- [Protokoll](https://example.org/p) anbei", $message->getTextBody());

        // a long link address does not use up the snippet
        $message->setBody('[Jetzt ansehen](https://example.org/'.str_repeat('x', 400).') und **antworten** '.str_repeat('ä', 300));
        self::assertStringStartsWith('Jetzt ansehen und antworten ää', $message->getSnippet());
        self::assertSame(255, mb_strlen($message->getSnippet()));

        // HTML only: its text, taken literally
        self::assertSame('2 ** 3 & mehr', $message->setBody(' ', '<style>a{}</style><p>2 ** 3 &amp; mehr</p>')->getSnippet());
    }
}
