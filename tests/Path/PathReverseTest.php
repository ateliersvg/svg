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
 * A reversed path draws the same shapes, each subpath run backwards.
 */
#[CoversClass(Path::class)]
final class PathReverseTest extends TestCase
{
    #[DataProvider('paths')]
    public function testDrawsTheSameShapeBackwards(string $d): void
    {
        $path = Path::parse($d);
        $reversed = $path->reverse();
        $length = $path->getLength();

        $this->assertEqualsWithDelta($length, $reversed->getLength(), 1e-6);

        $areas = $this->subpathAreas($path);
        $reversedAreas = $this->subpathAreas($reversed);
        $this->assertCount(count($areas), $reversedAreas);
        foreach ($areas as $i => $area) {
            $this->assertEqualsWithDelta(-$area, $reversedAreas[$i], 1e-6);
        }
    }

    #[DataProvider('singleSubpaths')]
    public function testRunsAlongTheSamePointsInTheOtherDirection(string $d): void
    {
        $path = Path::parse($d);
        $reversed = $path->reverse();
        $length = $path->getLength();

        foreach ([0.1, 0.35, 0.5, 0.8] as $ratio) {
            $forward = $path->getPointAtLength($length * $ratio);
            $backward = $reversed->getPointAtLength($length * (1 - $ratio));
            $this->assertNotNull($forward);
            $this->assertNotNull($backward);
            $this->assertEqualsWithDelta(0, $forward->distanceTo($backward), 0.05);
        }
    }

    public function testKeepsTheCommandsOfEachSegment(): void
    {
        $reversed = Path::parse('M0 0 C0 20 20 20 20 0 A10 10 0 0 1 40 0 Q50 10 60 0 H70 V10 Z M100 100 L110 100')->reverse();

        $this->assertSame('M0,0L70,10V0H60Q50,10 40,0A10,10 0 0,0 20,0C20,20 0,20 0,0ZM110,100L100,100', $reversed->toString());
    }

    public function testWritesSmoothCurvesInExplicitForm(): void
    {
        $reversed = Path::parse('M0 0 C0 20 20 20 20 0 S40 -20 40 0 M0 50 Q10 70 20 50 T40 50')->reverse();

        $this->assertSame('M40,0C40,-20 20,-20 20,0C20,20 0,20 0,0M40,50Q30,30 20,50Q10,70 0,50', $reversed->toString());
    }

    /** @return iterable<string, array{string}> */
    public static function paths(): iterable
    {
        yield from self::singleSubpaths();
        yield 'two subpaths' => ['M0 0 H100 V100 H0 Z M25 25 V75 H75 V25 Z'];
        yield 'relative subpath after close' => ['M10 10 h10 v10 z l5 20 h-10 z'];
    }

    /** @return iterable<string, array{string}> */
    public static function singleSubpaths(): iterable
    {
        yield 'closed polygon' => ['M0 0 L10 0 L10 10 Z'];
        yield 'curves and arc' => ['M0 0 C0 20 20 20 20 0 A10 10 0 0 1 40 0 Q50 10 60 0'];
        yield 'circle' => ['M60 0 A60 60 0 0 1 120 60 A60 60 0 0 1 60 120 A60 60 0 0 1 0 60 A60 60 0 0 1 60 0 Z'];
        yield 'smooth curves' => ['M0 0 C0 20 20 20 20 0 S40 -20 40 0 T60 0'];
    }

    /** @return list<float> */
    private function subpathAreas(Path $path): array
    {
        return (new PathAnalyzer((new PathParser())->parse($path->toString())))->getSubpathAreas();
    }
}
