<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Search\SpellingSuggester;
use PHPUnit\Framework\TestCase;

final class SpellingSuggesterTest extends TestCase
{
    public function testDistanceCountsCharactersNotBytes(): void
    {
        self::assertSame(0, SpellingSuggester::distance('schulweg', 'schulweg'));
        self::assertSame(1, SpellingSuggester::distance('übergabe', 'ubergabe'));
        self::assertSame(2, SpellingSuggester::distance('elternbeirta', 'elternbeirat'));
        // stops early above the limit
        self::assertSame(2, SpellingSuggester::distance('kita', 'schulamt', 1));
    }

    public function testClosestWordWithinTheAllowedDistance(): void
    {
        $words = ['elternbeirat', 'elternabend', 'kita', 'kitas'];
        self::assertSame('elternbeirat', SpellingSuggester::closest('elternbeirta', $words));
        self::assertSame('kita', SpellingSuggester::closest('kitta', $words));
        // short words allow one change only
        self::assertNull(SpellingSuggester::closest('haus', ['maus2x', 'baum']));
        self::assertNull(SpellingSuggester::closest('sommerfest', $words));
    }
}
