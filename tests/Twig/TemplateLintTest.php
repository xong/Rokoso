<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Layout rules that are easy to break again without noticing.
 */
final class TemplateLintTest extends TestCase
{
    /**
     * Horizontally scrolling tab and filter bars need .tabs-scroll: overflow-x-auto alone also makes overflow-y auto,
     * and one pixel of an underline or focus ring then shows a needless vertical scrollbar.
     */
    public function testScrollingBarsUseTabsScroll(): void
    {
        $offenders = [];
        foreach ((new Finder())->files()->in(\dirname(__DIR__, 2).'/templates')->name('*.twig') as $file) {
            preg_match_all('/<(\w+)\b[^>]*\bclass="([^"]*)"/', $file->getContents(), $matches, \PREG_SET_ORDER);
            foreach ($matches as [, $tag, $class]) {
                $classes = preg_split('/\s+/', $class) ?: [];
                if (\in_array('overflow-x-auto', $classes, true) && !\in_array('overflow-y-hidden', $classes, true)
                    && ('nav' === $tag || \in_array('flex', $classes, true))) {
                    $offenders[] = $file->getRelativePathname().': <'.$tag.' class="'.$class.'">';
                }
            }
        }

        self::assertSame([], $offenders, 'Use the class tabs-scroll instead of overflow-x-auto for scrolling bars.');
    }
}
