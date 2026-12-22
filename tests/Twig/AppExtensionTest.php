<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\AppExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

final class AppExtensionTest extends TestCase
{
    public function testDateGroups(): void
    {
        $ext = new AppExtension(new IdentityTranslator());
        $tz = new \DateTimeZone('Europe/Berlin');

        self::assertSame('today', $ext->dateGroup(new \DateTimeImmutable('now', $tz)));
        self::assertSame('yesterday', $ext->dateGroup(new \DateTimeImmutable('yesterday 12:00', $tz)));
        self::assertSame('week', $ext->dateGroup(new \DateTimeImmutable('-5 days', $tz)));
        self::assertSame('month', $ext->dateGroup(new \DateTimeImmutable('-20 days', $tz)));
        self::assertSame('older', $ext->dateGroup(new \DateTimeImmutable('-60 days', $tz)));
    }

    public function testShortDateShowsTheDayOfFutureDates(): void
    {
        $ext = new AppExtension(new IdentityTranslator());
        $tz = new \DateTimeZone('Europe/Berlin');

        self::assertSame('19:30', $ext->shortDate(new \DateTimeImmutable('today 19:30', $tz)));
        self::assertSame('date.tomorrow 19:30', $ext->shortDate(new \DateTimeImmutable('tomorrow 19:30', $tz)));
        $inThree = new \DateTimeImmutable('+3 days 18:00', $tz);
        self::assertSame('date.weekday.'.$inThree->format('w').' 18:00', $ext->shortDate($inThree));
        $later = new \DateTimeImmutable('+40 days 19:00', $tz);
        self::assertSame('date.weekday.'.$later->format('w').' '.$later->format($later->format('Y') === date('Y') ? 'd.m.' : 'd.m.Y').' 19:00', $ext->shortDate($later));
    }

    public function testDatesOfAppointmentsNameTheWeekday(): void
    {
        $ext = new AppExtension(new IdentityTranslator());
        $start = new \DateTimeImmutable('2027-01-14 19:00', new \DateTimeZone('Europe/Berlin'));

        self::assertSame('date.weekday.4 14.01.2027 19:00', $ext->weekdayDate($start));
        self::assertSame('date.weekday.4 14.01.2027 19:00 – 21:00', $ext->weekdayDate($start, $start->modify('+2 hours')));
        self::assertSame('date.weekday.4 14.01.2027', $ext->weekdayDate($start, null, false));
    }

    public function testInitialsAndFilesize(): void
    {
        $ext = new AppExtension(new IdentityTranslator());

        self::assertSame('AS', $ext->initials('Anna Maria Schulz'));
        self::assertSame('E', $ext->initials('eva@example.org'));
        self::assertSame('EM', $ext->initials('eva.mueller@example.org'));
        self::assertSame('1,5 KB', $ext->filesize(1536));
    }
}
