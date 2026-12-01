<?php

declare(strict_types=1);

namespace Atelier\Svg\Tests\Path;

use Atelier\Svg\Path\PathAnalyzer;
use Atelier\Svg\Path\PathParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * S and T reflect the previous control point, so they measure like the C and Q they stand for.
 */
#[CoversClass(PathAnalyzer::class)]
final class PathAnalyzerSmoothCurveTest extends TestCase
{
    #[DataProvider('equivalentPaths')]
    public function testMeasuresLikeTheExplicitCurve(string $smooth, string $explicit): void
    {
        $a = $this->analyze($smooth);
        $b = $this->analyze($explicit);

        $this->assertEqualsWithDelta($b->getLength(), $a->getLength(), 1e-9);

        $boxA = $a->getBoundingBox();
        $boxB = $b->getBoundingBox();
        $this->assertEqualsWithDelta($boxB->minX, $boxA->minX, 1e-9);
        $this->assertEqualsWithDelta($boxB->minY, $boxA->minY, 1e-9);
        $this->assertEqualsWithDelta($boxB->maxX, $boxA->maxX, 1e-9);
        $this->assertEqualsWithDelta($boxB->maxY, $boxA->maxY, 1e-9);

        $pointA = $a->getPointAtLength($a->getLength() * 0.8);
        $pointB = $b->getPointAtLength($b->getLength() * 0.8);
        $this->assertNotNull($pointA);
        $this->assertNotNull($pointB);
        $this->assertEqualsWithDelta($pointB->x, $pointA->x, 1e-9);
        $this->assertEqualsWithDelta($pointB->y, $pointA->y, 1e-9);

        $this->assertEquals($b->getVertices(), $a->getVertices());
    }

    /** @return iterable<string, array{string, string}> */
    public static function equivalentPaths(): iterable
    {
        yield 'S after C' => ['M0 0 C0 20 20 20 20 0 S40 -20 40 0', 'M0 0 C0 20 20 20 20 0 C20 -20 40 -20 40 0'];
        yield 'S after S' => ['M0 0 C0 20 20 20 20 0 S40 -20 40 0 S60 20 60 0', 'M0 0 C0 20 20 20 20 0 C20 -20 40 -20 40 0 C40 20 60 20 60 0'];
        yield 'S after a line' => ['M0 0 L10 0 S30 20 30 0', 'M0 0 L10 0 C10 0 30 20 30 0'];
        yield 'T after Q' => ['M0 0 Q10 20 20 0 T40 0', 'M0 0 Q10 20 20 0 Q30 -20 40 0'];
        yield 'T after T' => ['M0 0 Q10 20 20 0 T40 0 T60 0', 'M0 0 Q10 20 20 0 Q30 -20 40 0 Q50 20 60 0'];
        yield 'T after a line' => ['M0 0 L10 0 T30 0', 'M0 0 L10 0 Q10 0 30 0'];
    }

    private function analyze(string $d): PathAnalyzer
    {
        return new PathAnalyzer((new PathParser())->parse($d));
    }
}
