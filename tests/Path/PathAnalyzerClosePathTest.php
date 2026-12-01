<?php

declare(strict_types=1);

namespace Atelier\Svg\Tests\Path;

use Atelier\Svg\Geometry\Point;
use Atelier\Svg\Path\PathAnalyzer;
use Atelier\Svg\Path\PathParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Z draws the closing segment and returns the pen to the start of its subpath.
 */
#[CoversClass(PathAnalyzer::class)]
final class PathAnalyzerClosePathTest extends TestCase
{
    public function testCountsTheClosingSegment(): void
    {
        $this->assertEqualsWithDelta(20 + 10 * M_SQRT2, $this->analyze('M0 0 L10 0 L10 10 Z')->getLength(), 1e-9);
    }

    public function testFindsPointsOnTheClosingSegment(): void
    {
        $point = $this->analyze('M0 0 H10 V10 H0 Z')->getPointAtLength(35);

        $this->assertNotNull($point);
        $this->assertEqualsWithDelta(0, $point->x, 1e-9);
        $this->assertEqualsWithDelta(5, $point->y, 1e-9);
    }

    public function testStartsTheNextCommandAtTheSubpathStart(): void
    {
        // After Z the pen is back on (0, 0), so the line runs from there to (0, 20)
        $analyzer = $this->analyze('M0 0 H10 V10 Z L0 20');

        $this->assertEqualsWithDelta(20 + 10 * M_SQRT2 + 20, $analyzer->getLength(), 1e-9);
        $this->assertEquals(new Point(0, 20), $analyzer->getVertices()[array_key_last($analyzer->getVertices())]);
    }

    public function testTreatsEachSubpathAsItsOwnContour(): void
    {
        $donut = $this->analyze('M0 0 H100 V100 H0 Z M25 25 V75 H75 V25 Z');

        $this->assertTrue($donut->containsPoint(new Point(10, 50)));
        $this->assertTrue($donut->containsPoint(new Point(50, 90)));
        $this->assertFalse($donut->containsPoint(new Point(50, 50)));
        $this->assertFalse($donut->containsPoint(new Point(150, 50)));
    }

    public function testResetsTheSmoothReflectionAfterClosing(): void
    {
        // After Z, an S has no curve before it: its first control point is the current point
        $this->assertEqualsWithDelta(
            $this->analyze('M0 0 C0 10 10 10 10 0 Z C0 0 20 10 20 0')->getLength(),
            $this->analyze('M0 0 C0 10 10 10 10 0 Z S20 10 20 0')->getLength(),
            1e-9
        );
    }

    private function analyze(string $d): PathAnalyzer
    {
        return new PathAnalyzer((new PathParser())->parse($d));
    }
}
