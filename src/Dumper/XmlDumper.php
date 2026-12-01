<?php

declare(strict_types=1);

namespace Atelier\Svg\Dumper;

use Atelier\Svg\Document;
use Atelier\Svg\Dumper\Formatter\XmlFormatterInterface;
use Atelier\Svg\Element\ContainerElementInterface;
use Atelier\Svg\Element\ElementInterface;
use Atelier\Svg\Exception\RuntimeException;

abstract class XmlDumper implements DumperInterface
{
    private const string SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

    private const string XLINK_NAMESPACE = 'http://www.w3.org/1999/xlink';

    private const string XMLNS_NAMESPACE = 'http://www.w3.org/2000/xmlns/';

    private const string XML_NAMESPACE = 'http://www.w3.org/XML/1998/namespace';

    private ?XmlFormatterInterface $formatter = null;

    /**
     * Namespace URIs by prefix, from the xmlns:* attributes the document holds.
     *
     * @var array<string, string>
     */
    private array $namespaces = [];

    private bool $includeXmlDeclaration = true;

    public function includeXmlDeclaration(bool $include): static
    {
        $this->includeXmlDeclaration = $include;

        return $this;
    }

    /**
     * @throws RuntimeException If the document has no root element
     */
    public function dump(Document $document): string
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $this->getFormatter()->configure($dom);

        $root = $this->buildDom($document, $dom);
        $dom->appendChild($root);

        $xml = $this->getFormatter()->serialize($dom);

        return $this->includeXmlDeclaration ? $xml : $this->stripXmlDeclaration($xml);
    }

    /**
     * @throws RuntimeException If the document has no root element or the file cannot be written
     */
    public function dumpToFile(Document $document, string $path): void
    {
        $xml = $this->dump($document);
        if (false === @file_put_contents($path, $xml)) {
            throw new RuntimeException("Failed to write to: $path");
        }
    }

    abstract protected function createFormatter(): XmlFormatterInterface;

    protected function getFormatter(): XmlFormatterInterface
    {
        return $this->formatter ??= $this->createFormatter();
    }

    protected function buildDom(Document $document, \DOMDocument $dom): \DOMElement
    {
        $rootElement = $document->getRootElement();

        if (null === $rootElement) {
            throw new RuntimeException('Document has no root element');
        }

        // Declarations on the root cover attributes the root itself carries
        $this->namespaces = ['xlink' => self::XLINK_NAMESPACE];
        foreach ($rootElement->getAttributes() as $name => $value) {
            if (str_starts_with($name, 'xmlns:')) {
                $this->namespaces[substr($name, 6)] = $value;
            }
        }

        $root = $this->createDomElement($rootElement, $dom);
        $this->populateElement($rootElement, $root, $root, $dom);

        return $root;
    }

    private function createDomElement(ElementInterface $element, \DOMDocument $dom): \DOMElement
    {
        $tagName = $element->getTagName();

        if ('svg' === $tagName) {
            return $dom->createElementNS(self::SVG_NAMESPACE, $tagName);
        }

        return $dom->createElement($tagName);
    }

    /**
     * Writes the attributes, children and text of an SVG element onto its DOM element.
     *
     * Children are attached before their attributes are set, so a prefixed
     * attribute finds its namespace declared once on the root instead of
     * declaring it again on its own element. A declaration the document holds
     * is written only once an attribute uses its prefix.
     */
    private function populateElement(ElementInterface $element, \DOMElement $domElement, \DOMElement $root, \DOMDocument $dom): void
    {
        $textContent = null;
        foreach ($element->getAttributes() as $name => $value) {
            // Character data is stored as a pseudo-attribute, written as a text node
            if ('textContent' === $name) {
                $textContent = (string) $value;
                continue;
            }

            // Declared on the root once an attribute uses the prefix
            if (str_starts_with($name, 'xmlns:')) {
                $this->namespaces[substr($name, 6)] ??= (string) $value;
                continue;
            }

            $uri = $this->namespaceOf($name);
            if (null !== $uri) {
                $prefix = strstr($name, ':', true);
                if (self::XML_NAMESPACE !== $uri && null === $root->lookupNamespaceURI((string) $prefix)) {
                    $root->setAttributeNS(self::XMLNS_NAMESPACE, 'xmlns:'.$prefix, $uri);
                }
                $domElement->setAttributeNS($uri, $name, (string) $value);
                continue;
            }

            $domElement->setAttribute($name, (string) $value);
        }

        if ($element instanceof ContainerElementInterface) {
            foreach ($element->getChildren() as $child) {
                $childDomElement = $this->createDomElement($child, $dom);
                $domElement->appendChild($childDomElement);
                $this->populateElement($child, $childDomElement, $root, $dom);
            }
        }

        if (null !== $textContent && '' !== $textContent) {
            $domElement->appendChild($dom->createTextNode($textContent));
        }
    }

    /**
     * The namespace URI of a prefixed attribute name, when its prefix is known.
     */
    private function namespaceOf(string $name): ?string
    {
        $prefix = strstr($name, ':', true);
        if (false === $prefix) {
            return null;
        }

        if ('xml' === $prefix) {
            return self::XML_NAMESPACE;
        }

        return $this->namespaces[$prefix] ?? null;
    }

    private function stripXmlDeclaration(string $xml): string
    {
        return ltrim((string) preg_replace('/^<\?xml[^>]+>\s*/', '', $xml));
    }
}
