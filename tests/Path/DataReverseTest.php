<?php

declare(strict_types=1);

namespace Atelier\Svg\Tests\Path;

use Atelier\Svg\Path\Data;
use Atelier\Svg\Path\Path;
use Atelier\Svg\Path\PathParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Data reverses a path the way Path does: each subpath in place, every segment kept.
 */
#[CoversClass(Data::class)]
final class DataReverseTest extends TestCase
{
    #[DataProvider('paths')]
    public function testReversesEachSubpathAndKeepsItsSegments(string $d, string $reversed): void
    {
        $data = (new PathParser())->parse($d);

        $this->assertSame($reversed, $data->reverse()->toString());
        $this->assertSame($reversed, Path::parse($d)->reverse()->toString());
    }

    /** @return iterable<string, array{string, string}> */
    public static function paths(): iterable
    {
        yield 'curve, arc and a second subpath' => [
            'M0 0 C0 20 20 20 20 0 A10 10 0 0 1 40 0 M50 50 L60 60',
            'M40,0A10,10 0 0,0 20,0C20,20 0,20 0,0M60,60L50,50',
        ];
        yield 'closed triangle' => ['M0 0 L10 0 L10 10 Z', 'M0,0L10,10L10,0Z'];
        yield 'two closed squares with H and V' => [
            'M0 0 H10 V10 H0 Z M20 20 H30 V30 Z',
            'M0,0L0,10H10V0ZM20,20L30,30V20Z',
        ];
        yield 'smooth quadratic' => ['M0 0 Q10 20 20 0 T40 0', 'M40,0Q30,-20 20,0Q10,20 0,0'];
    }

    public function testKeepsAPathThatDrawsNothing(): void
    {
        $data = new Data((new PathParser())->parse('Z')->getSegments());

        $this->assertSame($data->toString(), $data->reverse()->toString());
    }
}
