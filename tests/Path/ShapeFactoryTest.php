<?php

namespace Atelier\Svg\Tests\Path;

use Atelier\Svg\Path\PathBuilder;
use Atelier\Svg\Path\ShapeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShapeFactory::class)]
final class ShapeFactoryTest extends TestCase
{
    public function testRectangle(): void
    {
        $rect = ShapeFactory::rectangle(0, 0, 100, 50);

        $this->assertInstanceOf(PathBuilder::class, $rect);
        $pathData = $rect->getPathData();
        $this->assertStringContainsString('M', $pathData);
        $this->assertStringContainsString('H', $pathData);
        $this->assertStringContainsString('V', $pathData);
        $this->assertStringContainsString('Z', $pathData);
    }

    public function testRectangleWithRoundedCorners(): void
    {
        $rect = ShapeFactory::rectangle(0, 0, 100, 50, 5, 5);

        $pathData = $rect->getPathData();
        $this->assertStringContainsString('A', $pathData); // Arc for rounded corners
    }

    public function testCircle(): void
    {
        $circle = ShapeFactory::circle(50, 50, 25);

        $this->assertInstanceOf(PathBuilder::class, $circle);
        $pathData = $circle->getPathData();
        $this->assertStringContainsString('M', $pathData);
        $this->assertStringContainsString('A', $pathData); // Arcs for circle
        $this->assertStringContainsString('Z', $pathData);
    }

    public function testEllipse(): void
    {
        $ellipse = ShapeFactory::ellipse(50, 50, 30, 20);

        $this->assertInstanceOf(PathBuilder::class, $ellipse);
        $pathData = $ellipse->getPathData();
        $this->assertStringContainsString('A', $pathData);
    }

    public function testPolygon(): void
    {
        $polygon = ShapeFactory::polygon(50, 50, 25, 6);

        $this->assertInstanceOf(PathBuilder::class, $polygon);
        $pathData = $polygon->getPathData();
        $this->assertStringContainsString('M', $pathData);
        $this->assertStringContainsString('L', $pathData);
        $this->assertStringContainsString('Z', $pathData);
    }

    public function testPolygonInvalidSides(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ShapeFactory::polygon(50, 50, 25, 2);
    }

    public function testStar(): void
    {
        $star = ShapeFactory::star(50, 50, 30, 15, 5);

        $this->assertInstanceOf(PathBuilder::class, $star);
        $pathData = $star->getPathData();
        $this->assertStringContainsString('M', $pathData);
        $this->assertStringContainsString('L', $pathData);
        $this->assertStringContainsString('Z', $pathData);
    }

    public function testStarInvalidPoints(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ShapeFactory::star(50, 50, 30, 15, 2);
    }

    public function testLine(): void
    {
        $line = ShapeFactory::line(0, 0, 100, 100);

        $this->assertInstanceOf(PathBuilder::class, $line);
        $pathData = $line->getPathData();
        $this->assertStringContainsString('M', $pathData);
        $this->assertStringContainsString('L', $pathData);
    }

    public function testPolyline(): void
    {
        $points = [[0, 0], [50, 25], [100, 50]];
        $polyline = ShapeFactory::polyline($points);

        $this->assertInstanceOf(PathBuilder::class, $polyline);
        $pathData = $polyline->getPathData();
        $this->assertStringContainsString('M', $pathData);
        $this->assertStringContainsString('L', $pathData);
        $this->assertStringNotContainsString('Z', $pathData); // Not closed
    }

    public function testPolylineEmpty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ShapeFactory::polyline([]);
    }

    public function testPolygonFromPoints(): void
    {
        $points = [[0, 0], [100, 0], [100, 100], [0, 100]];
        $polygon = ShapeFactory::polygonFromPoints($points);

        $this->assertInstanceOf(PathBuilder::class, $polygon);
        $pathData = $polygon->getPathData();
        $this->assertStringContainsString('Z', $pathData); // Closed
    }

    public function testPolygonFromPointsTooFew(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ShapeFactory::polygonFromPoints([[0, 0], [100, 0]]);
    }

    public function testPolylineReadsPointsInTheOrderGiven(): void
    {
        $points = array_filter([[5, 5], [0, 0], [10, 0], [10, 10]], static fn (array $point): bool => [5, 5] !== $point);

        $this->assertSame('M0,0L10,0L10,10', ShapeFactory::polyline($points)->toData()->toString());
        $this->assertSame('M0,0L10,0L10,10Z', ShapeFactory::polygonFromPoints($points)->toData()->toString());
    }

    public function testPolylineIgnoresKeysThatAreOutOfOrder(): void
    {
        $this->assertSame('M10,10L0,0L10,0', ShapeFactory::polyline([2 => [10, 10], 0 => [0, 0], 1 => [10, 0]])->toData()->toString());
    }
}
