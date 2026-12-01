<?php

declare(strict_types=1);

namespace Atelier\Svg\Tests\Path;

use Atelier\Svg\Path\Path;
use Atelier\Svg\Path\PathAnalyzer;
use Atelier\Svg\Path\PathParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Areas follow the drawn geometry, one signed area per subpath.
 */
#[CoversClass(Path::class)]
#[CoversClass(PathAnalyzer::class)]
final class PathAreaTest extends TestCase
{
    #[DataProvider('areas')]
    public function testMeasuresTheEnclosedArea(string $d, float $area): void
    {
        $this->assertEqualsWithDelta($area, Path::parse($d)->getArea(), 1e-6);
    }

    /** @return iterable<string, array{string, float}> */
    public static function areas(): iterable
    {
        yield 'square' => ['M0 0 H10 V10 H0 Z', 100.0];
        yield 'open triangle, closed for its area' => ['M0 0 L10 0 L10 10', 50.0];
        yield 'donut with a hole drawn the other way' => ['M0 0 H100 V100 H0 Z M25 25 V75 H75 V25 Z', 7500.0];
        yield 'two separate squares' => ['M0 0 H10 V10 H0 Z M20 0 H30 V10 H20 Z', 200.0];
        yield 'circle of four arcs' => ['M60 0 A60 60 0 0 1 120 60 A60 60 0 0 1 60 120 A60 60 0 0 1 0 60 A60 60 0 0 1 60 0 Z', 3600 * M_PI];
        yield 'rotated ellipse' => ['M0 0 A50 20 30 1 0 0.001 0 Z', 1000 * M_PI];
        yield 'parabolic segment' => ['M0 0 Q50 100 100 0 Z', 100 * 100 / 1.5 / 2];
        yield 'cubic and its smooth twin' => ['M0 0 C0 20 20 20 20 0 S40 -20 40 0 Z', 0.0];
        yield 'relative half disc' => ['M0 0 a10 10 0 0 1 20 0 z', 50 * M_PI];
    }

    public function testReturnsTheSignedAreaOfEachSubpath(): void
    {
        $areas = (new PathAnalyzer((new PathParser())->parse('M0 0 H100 V100 H0 Z M25 25 V75 H75 V25 Z M200 0 H210 V10 Z')))->getSubpathAreas();

        $this->assertCount(3, $areas);
        $this->assertEqualsWithDelta(10000, abs($areas[0]), 1e-9);
        $this->assertEqualsWithDelta(-2500 * ($areas[0] <=> 0), $areas[1], 1e-9);
        $this->assertEqualsWithDelta(50, abs($areas[2]), 1e-9);
    }
}
