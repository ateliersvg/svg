<?php

declare(strict_types=1);

namespace Atelier\Svg\Tests\Optimizer;

use Atelier\Svg\Document;
use Atelier\Svg\Element\ElementInterface;
use Atelier\Svg\Element\SvgElement;
use Atelier\Svg\Loader\DomLoader;
use Atelier\Svg\Optimizer\Optimizer;
use Atelier\Svg\Optimizer\OptimizerPresets;
use Atelier\Svg\Optimizer\Pass\OptimizerPassInterface;
use Atelier\Svg\Optimizer\Pass\RemoveXMLProcInstPass;
use Atelier\Svg\Svg;
use Atelier\Svg\Visitor\CallbackVisitor;
use Atelier\Svg\Visitor\Traverser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Optimizer::class)]
final class OptimizerTest extends TestCase
{
    public function testConstructorWithNoPasses(): void
    {
        $optimizer = new Optimizer();

        $this->assertInstanceOf(Optimizer::class, $optimizer);
        $this->assertSame([], $optimizer->getPasses());
    }

    public function testConstructorWithPasses(): void
    {
        $pass1 = $this->createStub(OptimizerPassInterface::class);
        $pass2 = $this->createStub(OptimizerPassInterface::class);

        $optimizer = new Optimizer([$pass1, $pass2]);

        $this->assertCount(2, $optimizer->getPasses());
        $this->assertSame([$pass1, $pass2], $optimizer->getPasses());
    }

    public function testAddPass(): void
    {
        $optimizer = new Optimizer();
        $pass = $this->createStub(OptimizerPassInterface::class);

        $result = $optimizer->addPass($pass);

        $this->assertSame($optimizer, $result);
        $this->assertCount(1, $optimizer->getPasses());
        $this->assertSame([$pass], $optimizer->getPasses());
    }

    public function testAddMultiplePasses(): void
    {
        $optimizer = new Optimizer();
        $pass1 = $this->createStub(OptimizerPassInterface::class);
        $pass2 = $this->createStub(OptimizerPassInterface::class);

        $optimizer->addPass($pass1);
        $optimizer->addPass($pass2);

        $this->assertCount(2, $optimizer->getPasses());
        $this->assertSame([$pass1, $pass2], $optimizer->getPasses());
    }

    public function testOptimizeWithNoPasses(): void
    {
        $optimizer = new Optimizer();
        $document = new Document(new SvgElement());

        $result = $optimizer->optimize($document);

        $this->assertSame($document, $result);
    }

    public function testOptimizeRunsAllPassesInSequence(): void
    {
        $document = new Document(new SvgElement());
        $executionOrder = [];

        $pass1 = $this->createMock(OptimizerPassInterface::class);
        $pass1->expects($this->once())
            ->method('optimize')
            ->with($document)
            ->willReturnCallback(function () use (&$executionOrder) {
                $executionOrder[] = 'pass1';
            });

        $pass2 = $this->createMock(OptimizerPassInterface::class);
        $pass2->expects($this->once())
            ->method('optimize')
            ->with($document)
            ->willReturnCallback(function () use (&$executionOrder) {
                $executionOrder[] = 'pass2';
            });

        $pass3 = $this->createMock(OptimizerPassInterface::class);
        $pass3->expects($this->once())
            ->method('optimize')
            ->with($document)
            ->willReturnCallback(function () use (&$executionOrder) {
                $executionOrder[] = 'pass3';
            });

        $optimizer = new Optimizer([$pass1, $pass2, $pass3]);
        $result = $optimizer->optimize($document);

        $this->assertSame($document, $result);
        $this->assertSame(['pass1', 'pass2', 'pass3'], $executionOrder);
    }

    public function testOptimizeReturnsDocument(): void
    {
        $document = new Document(new SvgElement());
        $pass = $this->createStub(OptimizerPassInterface::class);

        $optimizer = new Optimizer([$pass]);
        $result = $optimizer->optimize($document);

        $this->assertSame($document, $result);
    }

    public function testGetPasses(): void
    {
        $pass1 = $this->createStub(OptimizerPassInterface::class);
        $pass2 = $this->createStub(OptimizerPassInterface::class);

        $optimizer = new Optimizer([$pass1, $pass2]);

        $passes = $optimizer->getPasses();

        $this->assertIsArray($passes);
        $this->assertCount(2, $passes);
        $this->assertSame($pass1, $passes[0]);
        $this->assertSame($pass2, $passes[1]);
    }

    public function testPassesCanModifyDocument(): void
    {
        $svg = new SvgElement();
        $svg->setAttribute('test', 'original');
        $document = new Document($svg);

        $pass = $this->createMock(OptimizerPassInterface::class);
        $pass->expects($this->once())
            ->method('optimize')
            ->with($document)
            ->willReturnCallback(function (Document $doc) {
                $root = $doc->getRootElement();
                if (null !== $root) {
                    $root->setAttribute('test', 'modified');
                }
            });

        $optimizer = new Optimizer([$pass]);
        $optimizer->optimize($document);

        $this->assertSame('modified', $svg->getAttribute('test'));
    }

    public function testKeepInputWhenPassesGrowTheDocument(): void
    {
        $document = (new DomLoader())->loadFromString(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><g id="layer"><rect id="box" width="5" height="5"/></g></svg>'
        );
        $root = $document->getRootElement();
        $input = $document->toString();

        $result = (new Optimizer([$this->growingPass()], keepInputWhenLarger: true))->optimize($document);

        $this->assertSame($document, $result);
        $this->assertSame($root, $document->getRootElement());
        $this->assertSame($input, $document->toString());
    }

    public function testIndexIdsOfTheRestoredInput(): void
    {
        $document = (new DomLoader())->loadFromString(
            '<svg xmlns="http://www.w3.org/2000/svg"><g id="layer"><rect id="box" width="5" height="5"/></g></svg>'
        );
        $root = $document->getRootElement();
        $this->assertNotNull($root);

        (new Optimizer([$this->growingPass()], keepInputWhenLarger: true))->optimize($document);

        $box = $document->getElementById('box');
        $this->assertNotNull($box);
        $this->assertFalse($box->hasAttribute('data-grown'));
        $this->assertSame($root, $box->getParent()?->getParent());
        $this->assertSame($document->getElementById('layer'), $box->getParent());
    }

    public function testRestoreTheInputWithoutConstructorDefaults(): void
    {
        $document = (new DomLoader())->loadFromString(
            '<svg xmlns="http://www.w3.org/2000/svg"><style>rect{fill:red}</style><rect width="5" height="5"/></svg>'
        );
        $root = $document->getRootElement();
        $this->assertNotNull($root);
        $root->removeAttribute('version');
        $root->getChildren()[0]->removeAttribute('type');
        $input = $document->toString();

        (new Optimizer([$this->growingPass()], keepInputWhenLarger: true))->optimize($document);

        $this->assertSame($input, $document->toString());
    }

    public function testKeepGrowingOutputByDefault(): void
    {
        $document = (new DomLoader())->loadFromString(
            '<svg xmlns="http://www.w3.org/2000/svg"><rect id="box" width="5" height="5"/></svg>'
        );

        (new Optimizer([$this->growingPass()]))->optimize($document);

        $this->assertTrue($document->getElementById('box')?->hasAttribute('data-grown'));
    }

    public function testRestoreTheXmlDeclarationSetting(): void
    {
        $document = (new DomLoader())->loadFromString(
            '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><rect width="5" height="5"/></svg>'
        );
        $input = $document->toString();

        (new Optimizer([new RemoveXMLProcInstPass(), $this->growingPass()], keepInputWhenLarger: true))->optimize($document);

        $this->assertFalse($document->getOmitXmlDeclaration());
        $this->assertSame($input, $document->toString());
    }

    #[DataProvider('presets')]
    public function testPresetOptimizationNeverGrowsTheDocument(string $preset): void
    {
        $document = (new DomLoader())->loadFromString($this->growingFixture());
        $inputSize = \strlen($document->toString());

        Optimizer::forDocument($document, $preset);

        $this->assertLessThanOrEqual($inputSize, \strlen($document->toString()));
    }

    #[DataProvider('facadePresetMethods')]
    public function testFacadePresetMethodsNeverGrowTheDocument(string $method): void
    {
        $svg = Svg::fromString($this->growingFixture());
        $inputSize = \strlen($svg->toString());

        $svg->{$method}();

        $this->assertLessThanOrEqual($inputSize, \strlen($svg->toString()));
    }

    #[DataProvider('shapeConvertingPresets')]
    public function testShapeConvertingPresetsDoNotGrowTheChartOnTheirOwn(string $preset): void
    {
        $document = (new DomLoader())->loadFromString($this->growingFixture());
        $inputSize = \strlen($document->toString());

        (new Optimizer(OptimizerPresets::get($preset)))->optimize($document);

        $this->assertLessThanOrEqual($inputSize, \strlen($document->toString()));
    }

    /** @return iterable<string, array{string}> */
    public static function shapeConvertingPresets(): iterable
    {
        yield 'web' => ['web'];
        yield 'aggressive' => ['aggressive'];
    }

    /** @return iterable<string, array{string}> */
    public static function presets(): iterable
    {
        foreach (['safe', 'default', 'web', 'aggressive'] as $preset) {
            yield $preset => [$preset];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function facadePresetMethods(): iterable
    {
        foreach (['optimize', 'optimizeSafe', 'optimizeWeb', 'optimizeAggressive'] as $method) {
            yield $method => [$method];
        }
    }

    /**
     * A small chart the web and aggressive presets grew by converting shapes to longer paths.
     */
    private function growingFixture(): string
    {
        $markup = file_get_contents(__DIR__.'/../fixtures/benchmark/chart-small.svg');
        $this->assertNotFalse($markup);

        return $markup;
    }

    /**
     * A pass that adds a 50-character attribute to every element.
     */
    private function growingPass(): OptimizerPassInterface
    {
        return new class implements OptimizerPassInterface {
            public function getName(): string
            {
                return 'grow';
            }

            public function optimize(Document $document): void
            {
                $root = $document->getRootElement();
                if (null !== $root) {
                    (new Traverser(new CallbackVisitor(static function (ElementInterface $element): bool {
                        $element->setAttribute('data-grown', str_repeat('x', 50));

                        return true;
                    })))->traverse($root);
                }
            }
        };
    }
}
