<?php

declare(strict_types=1);

namespace App\Tests\Mail;

use App\Mail\ReplyText;
use PHPUnit\Framework\TestCase;

/**
 * The new text of an answer by email, without quote and signature.
 */
final class ReplyTextTest extends TestCase
{
    public function testCutsAtTheQuoteHeaderOfCommonMailPrograms(): void
    {
        self::assertSame('Passt, ich bringe Kuchen mit.', ReplyText::extract("Passt, ich bringe Kuchen mit.\n\nAm 20.12.2026 um 10:00 schrieb Rokoso <system@rokoso.de>:\n> Eva hat kommentiert"));
        self::assertSame('Fine by me.', ReplyText::extract("Fine by me.\n\nOn Mon, Dec 21, 2026 at 9:00 AM Rokoso <system@rokoso.de>\nwrote:\n> Eva commented"));
        self::assertSame('Ok', ReplyText::extract("Ok\n\n-----Ursprüngliche Nachricht-----\nVon: Rokoso\nGesendet: Montag"));
        self::assertSame('Ok', ReplyText::extract("Ok\r\n\r\nVon: Rokoso <system@rokoso.de>\r\nGesendet: Montag, 21. Dezember 2026 09:00\r\nAn: Eva"));
        self::assertSame('Ok', ReplyText::extract("Ok\n> zitiert\n> noch mehr"));
    }

    public function testCutsAtMarkerAndSignatureButKeepsSentences(): void
    {
        self::assertSame("Erste Zeile\nZweite Zeile", ReplyText::extract("Erste Zeile\nZweite Zeile\n##- Antworte oberhalb dieser Zeile -##\nalter Text"));
        self::assertSame('Bis morgen', ReplyText::extract("Bis morgen\n-- \nEva Owner\nVorsitz"));
        // a sentence starting like a quote header stays
        self::assertSame('Am Montag schrieb ich dem Amt, Antwort steht aus.', ReplyText::extract('Am Montag schrieb ich dem Amt, Antwort steht aus.'));
        self::assertSame('Von: wem auch immer', ReplyText::extract('Von: wem auch immer'));
        self::assertSame('', ReplyText::extract("\n> nur Zitat\n"));
    }

    public function testHtmlWithoutTextPart(): void
    {
        self::assertSame('Gerne!', trim(ReplyText::extract(ReplyText::fromHtml('<div dir="ltr">Gerne!</div><div class="gmail_quote"><blockquote>alt</blockquote></div>'))));
    }
}
