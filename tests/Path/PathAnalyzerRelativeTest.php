<?php

declare(strict_types=1);

namespace Atelier\Svg\Tests\Path;

use Atelier\Svg\Path\PathAnalyzer;
use Atelier\Svg\Path\PathParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Relative commands measure like the absolute commands they stand for.
 */
#[CoversClass(PathAnalyzer::class)]
final class PathAnalyzerRelativeTest extends TestCase
{
    #[DataProvider('equivalentPaths')]
    public function testMeasuresLikeTheAbsolutePath(string $relative, string $absolute): void
    {
        $a = $this->analyze($relative);
        $b = $this->analyze($absolute);

        $this->assertEqualsWithDelta($b->getLength(), $a->getLength(), 1e-9);
        $this->assertEquals($b->getBoundingBox(), $a->getBoundingBox());
        $this->assertEquals($b->getVertices(), $a->getVertices());
        $this->assertEquals($b->getPointAtLength($b->getLength() * 0.7), $a->getPointAtLength($a->getLength() * 0.7));
    }

    public function testResolvesARelativeMoveAfterClosingFromTheSubpathStart(): void
    {
        $box = $this->analyze('M10 10 h10 v10 z m30 0 h10')->getBoundingBox();

        $this->assertEquals(10, $box->minX);
        $this->assertEquals(50, $box->maxX);
    }

    /** @return iterable<string, array{string, string}> */
    public static function equivalentPaths(): iterable
    {
        yield 'l' => ['M0 0 l10 0 l0 10', 'M0 0 L10 0 L10 10'];
        yield 'h and v' => ['M5 5 h10 v10 h-10', 'M5 5 H15 V15 H5'];
        yield 'c and s' => ['M10 10 c0 20 20 20 20 0 s20 -20 20 0', 'M10 10 C10 30 30 30 30 10 S50 -10 50 10'];
        yield 'q and t' => ['M10 10 q10 20 20 0 t20 0', 'M10 10 Q20 30 30 10 T50 10'];
        yield 'a' => ['M10 60 a60 60 0 0 1 60 -60', 'M10 60 A60 60 0 0 1 70 0'];
        yield 'm after m' => ['M10 10 l5 0 m10 10 l5 0', 'M10 10 L15 10 M25 20 L30 20'];
    }

    private function analyze(string $d): PathAnalyzer
    {
        return new PathAnalyzer((new PathParser())->parse($d));
    }
}
