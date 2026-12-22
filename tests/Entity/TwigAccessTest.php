<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class TwigAccessTest extends TestCase
{
    /**
     * Twig resolves `survey.open` to a method open() before isOpen()/getOpen(): a method that changes the object and shares
     * its name with a getter would be run by merely showing the page.
     */
    public function testNoChangingMethodHidesAGetter(): void
    {
        $offenders = [];
        foreach ((new Finder())->files()->in(\dirname(__DIR__, 2).'/src/Entity')->name('*.php')->depth(0) as $file) {
            /** @var class-string $class */
            $class = 'App\\Entity\\'.$file->getBasename('.php');
            $reflection = new \ReflectionClass($class);
            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                foreach (['is', 'get', 'has'] as $prefix) {
                    if (!$method->isStatic() && $reflection->hasMethod($prefix.$method->getName())
                        && \in_array((string) $method->getReturnType(), ['', 'void', 'self', 'static'], true)) {
                        $offenders[] = $class.'::'.$method->getName().'()';
                    }
                }
            }
        }

        self::assertSame([], $offenders);
    }
}
