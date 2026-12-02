<?php

declare(strict_types=1);

namespace Atelier\Svg\Tests\Path;

use Atelier\Svg\Path\Path;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * isClockwise() reads the sign of the signed area, summed over the subpaths.
 */
#[CoversClass(Path::class)]
final class PathWindingTest extends TestCase
{
    #[DataProvider('paths')]
    public function testReadsTheSignOfTheSignedArea(string $d, bool $clockwise): void
    {
        $this->assertSame($clockwise, Path::parse($d)->isClockwise());
        $this->assertSame(!$clockwise, Path::parse($d)->reverse()->isClockwise());
    }

    /** @return iterable<string, array{string, bool}> */
    public static function paths(): iterable
    {
        yield 'square, positive area' => ['M0 0 H10 V10 H0 Z', false];
        yield 'square, negative area' => ['M0 0 V10 H10 V0 Z', true];
        yield 'two triangles drawn the same way' => ['M0 0 H10 V10 Z M50 50 V0 H60 Z', false];
        yield 'donut, read from its outer contour' => ['M0 0 H100 V100 H0 Z M25 25 V75 H75 V25 Z', false];
        yield 'half disc drawn with an arc' => ['M0 0 A10 10 0 0 0 20 0 Z', true];
    }
}
