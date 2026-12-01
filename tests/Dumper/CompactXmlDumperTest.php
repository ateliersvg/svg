<?php

declare(strict_types=1);

namespace Atelier\Svg\Tests\Dumper;

use Atelier\Svg\Document;
use Atelier\Svg\Dumper\CompactXmlDumper;
use Atelier\Svg\Dumper\XmlDumper;
use Atelier\Svg\Element\PathElement;
use Atelier\Svg\Element\Shape\CircleElement;
use Atelier\Svg\Element\Shape\RectElement;
use Atelier\Svg\Element\Structural\GroupElement;
use Atelier\Svg\Element\Structural\UseElement;
use Atelier\Svg\Element\SvgElement;
use Atelier\Svg\Loader\DomLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CompactXmlDumper::class)]
#[CoversClass(XmlDumper::class)]
final class CompactXmlDumperTest extends TestCase
{
    private CompactXmlDumper $dumper;

    protected function setUp(): void
    {
        $this->dumper = new CompactXmlDumper();
    }

    public function testDumpSimpleSvg(): void
    {
        $document = new Document();
        $svg = new SvgElement();
        $svg->setWidth(100);
        $svg->setHeight(100);
        $document->setRootElement($svg);

        $output = $this->dumper->dump($document);

        $this->assertStringContainsString('<svg', $output);
        $this->assertStringContainsString('width="100"', $output);
        $this->assertStringContainsString('height="100"', $output);
    }

    public function testDumpProducesValidXml(): void
    {
        $document = new Document();
        $svg = new SvgElement();
        $svg->setWidth(200);
        $svg->setHeight(200);
        $document->setRootElement($svg);

        $output = $this->dumper->dump($document);

        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($output));
    }

    public function testDumpWithChildElements(): void
    {
        $document = new Document();
        $svg = new SvgElement();

        $rect = new RectElement();
        $rect->setX(10);
        $rect->setY(20);
        $rect->setWidth(50);
        $rect->setHeight(30);

        $svg->appendChild($rect);
        $document->setRootElement($svg);

        $output = $this->dumper->dump($document);

        $this->assertStringContainsString('<rect', $output);
        $this->assertStringContainsString('x="10"', $output);
    }

    public function testDumpNestedElements(): void
    {
        $document = new Document();
        $svg = new SvgElement();

        $group = new GroupElement();
        $group->setAttribute('id', 'g1');

        $circle = new CircleElement();
        $circle->setRadius(25);

        $group->appendChild($circle);
        $svg->appendChild($group);
        $document->setRootElement($svg);

        $output = $this->dumper->dump($document);

        $this->assertStringContainsString('<g', $output);
        $this->assertStringContainsString('id="g1"', $output);
        $this->assertStringContainsString('<circle', $output);
    }

    public function testDumpPathElement(): void
    {
        $document = new Document();
        $svg = new SvgElement();

        $path = new PathElement();
        $path->setPathData('M 0 0 L 10 10');
        $path->setAttribute('fill', 'none');

        $svg->appendChild($path);
        $document->setRootElement($svg);

        $output = $this->dumper->dump($document);

        $this->assertStringContainsString('<path', $output);
        $this->assertStringContainsString('d="M 0 0 L 10 10"', $output);
        $this->assertStringContainsString('fill="none"', $output);
    }

    public function testDumpWithoutXmlDeclaration(): void
    {
        $document = new Document();
        $svg = new SvgElement();
        $document->setRootElement($svg);

        $output = $this->dumper->includeXmlDeclaration(false)->dump($document);

        $this->assertDoesNotMatchRegularExpression('/^<\?xml/i', $output);
        $this->assertStringStartsWith('<svg', ltrim($output));
    }

    public function testDumpWithXmlDeclarationByDefault(): void
    {
        $document = new Document();
        $svg = new SvgElement();
        $document->setRootElement($svg);

        $output = $this->dumper->dump($document);

        $this->assertStringContainsString('<?xml', $output);
    }

    public function testDumpThrowsExceptionWhenNoRootElement(): void
    {
        $document = new Document();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Document has no root element');

        $this->dumper->dump($document);
    }

    public function testDumpToFile(): void
    {
        $document = new Document();
        $svg = new SvgElement();
        $svg->setWidth(50);
        $document->setRootElement($svg);

        $tempFile = sys_get_temp_dir().'/test_compact_dumper_'.uniqid().'.svg';

        try {
            $this->dumper->dumpToFile($document, $tempFile);

            $this->assertFileExists($tempFile);

            $content = file_get_contents($tempFile);
            $this->assertIsString($content);
            $this->assertStringContainsString('<svg', $content);
        } finally {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
        }
    }

    public function testDumpCompactOutputIsNotPrettyPrinted(): void
    {
        $document = new Document();
        $svg = new SvgElement();

        $rect = new RectElement();
        $rect->setWidth(10);
        $rect->setHeight(10);
        $svg->appendChild($rect);
        $document->setRootElement($svg);

        $output = $this->dumper->includeXmlDeclaration(false)->dump($document);

        // Compact output should not have indentation between elements
        $this->assertStringNotContainsString('  <rect', $output);
    }

    public function testIncludeXmlDeclarationReturnsSelf(): void
    {
        $result = $this->dumper->includeXmlDeclaration(true);

        $this->assertSame($this->dumper, $result);
    }

    public function testWriteHrefAsHref(): void
    {
        $output = $this->dumpString(
            '<svg xmlns="http://www.w3.org/2000/svg"><defs><circle id="a" r="5"/></defs><use href="#a"/><use href="#a" x="10"/></svg>'
        );

        $this->assertSame(
            '<svg xmlns="http://www.w3.org/2000/svg" version="1.1"><defs><circle id="a" r="5"/></defs><use href="#a"/><use href="#a" x="10"/></svg>',
            $output,
        );
    }

    public function testWriteXlinkHrefAsXlinkHrefWithOneDeclaration(): void
    {
        $output = $this->dumpString(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
            .'<defs><circle id="a" r="5"/></defs><use xlink:href="#a"/><use xlink:href="#a" x="10"/></svg>'
        );

        $this->assertSame(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" version="1.1">'
            .'<defs><circle id="a" r="5"/></defs><use xlink:href="#a"/><use xlink:href="#a" x="10"/></svg>',
            $output,
        );
    }

    public function testDeclareXlinkNamespaceForEveryXlinkAttribute(): void
    {
        $output = $this->dumpString(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
            .'<image xlink:href="photo.png" width="5" height="5"/><a xlink:href="https://example.com" xlink:title="Home"><rect width="1" height="1"/></a></svg>'
        );

        $this->assertSame(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" version="1.1">'
            .'<image xlink:href="photo.png" width="5" height="5"/><a xlink:href="https://example.com" xlink:title="Home"><rect width="1" height="1"/></a></svg>',
            $output,
        );
        $this->assertTrue((new \DOMDocument())->loadXML($output));
    }

    public function testDeclareXlinkNamespaceOnBuiltDocument(): void
    {
        $svg = new SvgElement();
        $use = new UseElement();
        $use->setAttribute('xlink:href', '#a');
        $svg->appendChild($use);

        $output = $this->dumper->includeXmlDeclaration(false)->dump(new Document($svg));

        $this->assertSame(1, substr_count($output, 'xmlns:xlink='));
        $this->assertStringContainsString('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"', $output);
        $this->assertStringContainsString('<use xlink:href="#a"/>', $output);
    }

    public function testDeclareXlinkNamespaceOnceWhenTheDocumentStoresIt(): void
    {
        $svg = new SvgElement();
        $svg->setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
        $use = new UseElement();
        $use->setAttribute('xlink:href', '#a');
        $svg->appendChild($use);

        $output = $this->dumper->includeXmlDeclaration(false)->dump(new Document($svg));

        $this->assertSame(1, substr_count($output, 'xmlns:xlink='));
    }

    #[DataProvider('prefixedAttributes')]
    public function testKeepTheDeclarationOfAPrefixedAttribute(string $declaration, string $attribute): void
    {
        $output = $this->dumpString(
            '<svg xmlns="http://www.w3.org/2000/svg" '.$declaration.'><rect '.$attribute.' width="1" height="1"/></svg>'
        );

        $this->assertStringContainsString($declaration, $output);
        $this->assertStringContainsString($attribute, $output);
        $this->assertWellFormedWithNamespaces($output);
    }

    /** @return iterable<string, array{string, string}> */
    public static function prefixedAttributes(): iterable
    {
        yield 'custom prefix' => ['xmlns:foo="urn:foo"', 'foo:bar="1"'];
        yield 'inkscape' => ['xmlns:inkscape="http://www.inkscape.org/namespaces/inkscape"', 'inkscape:label="Leaf"'];
    }

    public function testDropAnUnusedXlinkDeclaration(): void
    {
        $output = $this->dumpString(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><use href="#a"/></svg>'
        );

        $this->assertStringNotContainsString('xlink', $output);
    }

    private function assertWellFormedWithNamespaces(string $xml): void
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $loaded = (new \DOMDocument())->loadXML($xml);
        $errors = array_map(static fn (\LibXMLError $error): string => trim($error->message), libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->assertTrue($loaded);
        $this->assertSame([], $errors);
    }

    private function dumpString(string $svg): string
    {
        return rtrim($this->dumper->includeXmlDeclaration(false)->dump((new DomLoader())->loadFromString($svg)));
    }
}
