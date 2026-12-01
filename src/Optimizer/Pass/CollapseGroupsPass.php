<?php

declare(strict_types=1);

namespace Atelier\Svg\Optimizer\Pass;

use Atelier\Svg\Document;
use Atelier\Svg\Element\ContainerElementInterface;
use Atelier\Svg\Element\ElementInterface;
use Atelier\Svg\Element\Structural\GroupElement;
use Atelier\Svg\Visitor\CallbackVisitor;
use Atelier\Svg\Visitor\Traverser;

/**
 * Optimization pass that collapses unnecessary group elements.
 *
 * This pass optimizes the document structure by:
 * - Removing empty <g> elements
 * - Collapsing groups with only one child
 * - Merging group attributes with child when possible
 *
 * A group stays when moving its attributes onto the child would change the
 * rendering: a style, or a class when the document has a stylesheet (the
 * cascade differs once they sit on the child), a non-inherited attribute or
 * an explicit "inherit" the child also sets, display="none" over a child
 * that sets its own display, a referenced id the child would overwrite, or
 * a clip-path, mask or filter whose coordinates the child's own transform
 * would change.
 */
final class CollapseGroupsPass implements OptimizerPassInterface
{
    /**
     * Inherited properties: a child value overrides the group value, so the
     * group value can be dropped when the child sets its own.
     *
     * @var list<string>
     */
    private const array INHERITED_PROPERTIES = [
        'clip-rule', 'color', 'color-interpolation', 'color-interpolation-filters',
        'cursor', 'direction', 'dominant-baseline', 'fill', 'fill-opacity', 'fill-rule',
        'font', 'font-family', 'font-size', 'font-size-adjust', 'font-stretch', 'font-style',
        'font-variant', 'font-weight', 'glyph-orientation-horizontal', 'glyph-orientation-vertical',
        'image-rendering', 'letter-spacing', 'marker', 'marker-end', 'marker-mid', 'marker-start',
        'paint-order', 'pointer-events', 'shape-rendering', 'stroke', 'stroke-dasharray',
        'stroke-dashoffset', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit',
        'stroke-opacity', 'stroke-width', 'text-anchor', 'text-decoration', 'text-rendering',
        'visibility', 'word-spacing', 'writing-mode',
    ];

    /**
     * Attributes resolved in the user space of the element that carries them.
     *
     * @var list<string>
     */
    private const array USER_SPACE_ATTRIBUTES = ['clip-path', 'mask', 'filter'];

    /** @var array<string, true> */
    private array $referencedIds = [];

    private bool $hasStylesheet = false;

    /**
     * Gets the name of this optimization pass.
     */
    public function getName(): string
    {
        return 'collapse-groups';
    }

    /**
     * Optimizes the document by collapsing unnecessary groups.
     *
     * @param Document $document The document to optimize
     */
    public function optimize(Document $document): void
    {
        $rootElement = $document->getRootElement();

        if (null === $rootElement) {
            return;
        }

        $this->referencedIds = $this->collectReferencedIds($rootElement);
        $this->hasStylesheet = !$document->findByTag('style')->isEmpty();

        // Process the root element if it's a container
        $this->collapseGroupsInElement($rootElement);
    }

    /**
     * Recursively collapses groups in an element and its children.
     *
     * @param ContainerElementInterface $element The element to process
     */
    private function collapseGroupsInElement(ContainerElementInterface $element): void
    {
        $children = $element->getChildren();
        $updatedChildren = [];
        $changed = false;

        foreach ($children as $child) {
            // First, recursively process children if they are containers
            if ($child instanceof ContainerElementInterface) {
                $this->collapseGroupsInElement($child);
            }

            // Check if this child is a group that should be collapsed
            if ($child instanceof GroupElement) {
                if (!$child->hasChildren()) {
                    // Remove empty groups
                    $changed = true;
                    continue;
                } elseif (1 === $child->getChildCount() && $this->canMergeInto($child, $child->getChildren()[0])) {
                    // Collapse groups with only one child
                    $singleChild = $child->getChildren()[0];

                    // Merge group attributes into the child if possible
                    $this->mergeAttributes($child, $singleChild);

                    // Keep the unwrapped child at the group's original painting position.
                    $child->clearChildren();
                    $updatedChildren[] = $singleChild;
                    $changed = true;
                    continue;
                }
            }
            $updatedChildren[] = $child;
        }

        if ($changed) {
            $element->clearChildren();
            foreach ($updatedChildren as $child) {
                $element->appendChild($child);
            }
        }
    }

    /**
     * Checks that every attribute of the group can move onto its only child
     * without changing what is drawn.
     */
    private function canMergeInto(GroupElement $group, ElementInterface $child): bool
    {
        foreach ($group->getAttributes() as $name => $value) {
            if ('style' === $name || ('class' === $name && $this->hasStylesheet)) {
                return false;
            }

            // Without a stylesheet a class draws nothing
            if ('class' === $name) {
                continue;
            }

            if ('transform' === $name) {
                continue;
            }

            if (in_array($name, self::USER_SPACE_ATTRIBUTES, true) && $child->hasAttribute('transform')) {
                return false;
            }

            $childValue = $child->getAttribute($name);
            if (null === $childValue) {
                continue;
            }

            if ('id' === $name) {
                if (isset($this->referencedIds[$value])) {
                    return false;
                }
                continue;
            }

            // Only display="none" on a group affects its children
            if ('display' === $name) {
                if ('none' === trim($value) && 'none' !== trim($childValue)) {
                    return false;
                }
                continue;
            }

            if (!in_array($name, self::INHERITED_PROPERTIES, true) || 'inherit' === trim($childValue)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Collects the ids referenced through href, url(#id) or a stylesheet.
     *
     * @return array<string, true>
     */
    private function collectReferencedIds(ElementInterface $root): array
    {
        $ids = [];
        (new Traverser(new CallbackVisitor(static function (ElementInterface $element) use (&$ids): bool {
            foreach ($element->getAttributes() as $name => $value) {
                if (('href' === $name || 'xlink:href' === $name) && str_starts_with($value, '#')) {
                    $ids[substr($value, 1)] = true;
                }

                $pattern = 'textContent' === $name ? '/#([A-Za-z_][\w.-]*)/' : '/url\(\s*[\'"]?#([^)\'"\s]+)/';
                if (preg_match_all($pattern, $value, $matches) > 0) {
                    foreach ($matches[1] as $id) {
                        $ids[$id] = true;
                    }
                }
            }

            return true;
        })))->traverse($root);

        return $ids;
    }

    /**
     * Merges attributes from a group into its child element.
     *
     * This method attempts to merge attributes from a parent group into its child.
     * Some attributes like transform need special handling to be properly combined.
     *
     * @param GroupElement     $group The group element
     * @param ElementInterface $child The child element
     */
    private function mergeAttributes(GroupElement $group, ElementInterface $child): void
    {
        $groupAttributes = $group->getAttributes();

        foreach ($groupAttributes as $name => $value) {
            // Special handling for transform attribute
            if ('transform' === $name) {
                $childTransform = $child->getAttribute('transform');

                if (null !== $childTransform) {
                    // Combine transforms: group transform is applied first, then child transform
                    $child->setAttribute('transform', $value.' '.$childTransform);
                } else {
                    $child->setAttribute('transform', $value);
                }
            } else {
                // For other attributes, only set if child doesn't have it
                if (!$child->hasAttribute($name)) {
                    $child->setAttribute($name, $value);
                }
            }
        }
    }
}
