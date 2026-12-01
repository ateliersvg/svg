<?php

declare(strict_types=1);

namespace Atelier\Svg\Tests\Path;

use Atelier\Svg\Geometry\Point;
use Atelier\Svg\Path\PathAnalyzer;
use Atelier\Svg\Path\PathParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Arcs are measured on the ellipse SVG draws, not on the chord between their endpoints.
 */
#[CoversClass(PathAnalyzer::class)]
final class PathAnalyzerArcTest extends TestCase
{
    /** A circle of radius 60 centered on (60, 60), drawn as four quarter arcs. */
    private const string CIRCLE = 'M60 0 A60 60 0 0 1 120 60 A60 60 0 0 1 60 120 A60 60 0 0 1 0 60 A60 60 0 0 1 60 0 Z';

    public function testMeasuresTheCirclePerimeter(): void
    {
        $this->assertEqualsWithDelta(120 * M_PI, $this->analyze(self::CIRCLE)->getLength(), 0.01);
    }

    public function testBoundsTheCircle(): void
    {
        $box = $this->analyze('M0 60 A60 60 0 1 1 120 60 A60 60 0 1 1 0 60 Z')->getBoundingBox();

        $this->assertEqualsWithDelta(0, $box->minX, 0.01);
        $this->assertEqualsWithDelta(0, $box->minY, 0.01);
        $this->assertEqualsWithDelta(120, $box->maxX, 0.01);
        $this->assertEqualsWithDelta(120, $box->maxY, 0.01);
    }

    public function testFindsPointsOnTheCircle(): void
    {
        $analyzer = $this->analyze(self::CIRCLE);

        $point = $analyzer->getPointAtLength(30 * M_PI / 2);
        $this->assertNotNull($point);
        $this->assertEqualsWithDelta(60, (new Point(60, 60))->distanceTo($point), 0.01);
        $this->assertEqualsWithDelta(60 + 60 * cos(-M_PI / 4), $point->x, 0.05);
        $this->assertEqualsWithDelta(60 + 60 * sin(-M_PI / 4), $point->y, 0.05);

        foreach ($analyzer->getVertices() as $vertex) {
            $this->assertEqualsWithDelta(60, (new Point(60, 60))->distanceTo($vertex), 0.01);
        }
    }

    public function testContainsPointsInsideTheCircleOnly(): void
    {
        $analyzer = $this->analyze(self::CIRCLE);

        $this->assertTrue($analyzer->containsPoint(new Point(60, 5)));
        $this->assertTrue($analyzer->containsPoint(new Point(100, 100)));
        $this->assertFalse($analyzer->containsPoint(new Point(5, 5)));
    }

    public function testScalesUpRadiiTooSmallToJoinTheEndpoints(): void
    {
        // SVG enlarges the radius to 50: a half circle
        $this->assertEqualsWithDelta(50 * M_PI, $this->analyze('M0 0 A10 10 0 0 1 100 0')->getLength(), 0.01);
    }

    public function testFollowsTheRotation(): void
    {
        // Half of an ellipse 100 tall and 40 wide, centered on (0, 50); sweep 1 bulges toward positive x
        foreach (['M0 0 A50 20 90 0 1 0 100' => 1, 'M0 0 A50 20 90 0 0 0 100' => -1] as $d => $side) {
            $analyzer = $this->analyze($d);

            foreach ($analyzer->getVertices() as $vertex) {
                $this->assertEqualsWithDelta(1.0, ($vertex->x / 20) ** 2 + (($vertex->y - 50) / 50) ** 2, 1e-6);
                $this->assertGreaterThanOrEqual(-1e-9, $side * $vertex->x);
            }

            $this->assertEqualsWithDelta(20, abs($side > 0 ? $analyzer->getBoundingBox()->maxX : $analyzer->getBoundingBox()->minX), 0.01);
        }
    }

    public function testFollowsTheLargeArcFlag(): void
    {
        $this->assertEqualsWithDelta(25 * M_PI, $this->analyze('M0 0 A50 50 0 0 1 50 50')->getLength(), 0.01);
        $this->assertEqualsWithDelta(75 * M_PI, $this->analyze('M0 0 A50 50 0 1 1 50 50')->getLength(), 0.01);
    }

    public function testMeasuresAZeroRadiusArcAsALine(): void
    {
        $this->assertEqualsWithDelta(100, $this->analyze('M0 0 A0 10 0 0 1 100 0')->getLength(), 1e-9);
    }

    private function analyze(string $d): PathAnalyzer
    {
        return new PathAnalyzer((new PathParser())->parse($d));
    }
}
