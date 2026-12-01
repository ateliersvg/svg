<?php

declare(strict_types=1);

namespace Atelier\Svg\Optimizer\Pass;

use Atelier\Svg\Document;
use Atelier\Svg\Element\ContainerElementInterface;
use Atelier\Svg\Element\Structural\GroupElement;

/**
 * Removes empty <g> elements that do not carry meaningful attributes.
 *
 * Useful when source SVGs include editor artefacts such as nested empty groups
 * that only bloat the markup. Groups with IDs, classes, or event handlers are
 * preserved since they might be referenced elsewhere.
 *
 * A group carrying presentation attributes is unwrapped only when copying them
 * onto the children that lack them costs no more than the <g> it removes. A
 * fill shared by a hundred children stays on the group.
 */
final class RemoveEmptyGroupsPass implements OptimizerPassInterface
{
    use PreservingAttributesTrait;

    /** @var list<string> */
    private array $preservingAttributes;

    /**
     * Attributes that can be safely propagated from a group to its children when unwrapping.
     *
     * Only inherited properties: a child value overrides the group value, so
     * copying the group value onto the children that lack it draws the same.
     * A non-inherited one such as opacity composes with the child's own value,
     * and vector-effect does nothing on a group, so neither can move.
     *
     * @var list<string>
     */
    private const array PROPAGATABLE_ATTRIBUTES = [
        'fill',
        'stroke',
        'stroke-width',
        'stroke-linecap',
        'stroke-linejoin',
        'stroke-dasharray',
        'stroke-dashoffset',
        'fill-opacity',
        'stroke-opacity',
        'color',
    ];

    /**
     * @param list<string>|null $preservingAttributes      attribute names that prevent removal
     * @param bool              $unwrapAttributeLessGroups whether to unwrap groups that have children but no attributes
     */
    public function __construct(?array $preservingAttributes = null, private bool $unwrapAttributeLessGroups = true)
    {
        $this->preservingAttributes = $preservingAttributes ?? $this->getDefaultPreservingAttributes();
    }

    public function getName(): string
    {
        return 'remove-empty-groups';
    }

    public function optimize(Document $document): void
    {
        $root = $document->getRootElement();

        if (null === $root) {
            return;
        }

        $this->processContainer($root);
    }

    private function processContainer(ContainerElementInterface $element): void
    {
        $children = $element->getChildren();

        foreach ($children as $child) {
            if ($child instanceof ContainerElementInterface) {
                $this->processContainer($child);
            }
        }

        $updatedChildren = [];
        $changed = false;

        foreach ($children as $child) {
            if ($child instanceof GroupElement) {
                if ($this->shouldRemoveGroup($child)) {
                    $changed = true;
                    continue;
                }

                if ($this->shouldUnwrapGroup($child)) {
                    $changed = true;

                    $this->propagateAttributes($child);

                    $grandChildren = $child->getChildren();
                    if (!empty($grandChildren)) {
                        $child->clearChildren();
                        foreach ($grandChildren as $grandChild) {
                            $updatedChildren[] = $grandChild;
                        }
                    }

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

    private function shouldRemoveGroup(GroupElement $group): bool
    {
        if ($group->hasChildren()) {
            return false;
        }

        return !$this->hasPreservingAttributes($group, $this->preservingAttributes);
    }

    private function shouldUnwrapGroup(GroupElement $group): bool
    {
        if (!$group->hasChildren()) {
            return false;
        }

        $attributes = $group->getAttributes();

        if (empty($attributes)) {
            return $this->unwrapAttributeLessGroups;
        }

        if ($this->hasPreservingAttributes($group, $this->preservingAttributes)) {
            return false;
        }

        foreach (array_keys($attributes) as $name) {
            if (!in_array($name, self::PROPAGATABLE_ATTRIBUTES, true)) {
                return false;
            }

            // A child that inherits explicitly would inherit from further up
            foreach ($group->getChildren() as $child) {
                if ('inherit' === trim($child->getAttribute($name) ?? '')) {
                    return false;
                }
            }
        }

        return $this->propagationCost($group) <= $this->wrapperCost($group);
    }

    /**
     * Bytes the attributes of a group take once copied onto every child lacking them.
     */
    private function propagationCost(GroupElement $group): int
    {
        $cost = 0;
        foreach ($group->getChildren() as $child) {
            foreach ($group->getAttributes() as $name => $value) {
                if (!$child->hasAttribute($name)) {
                    $cost += $this->attributeLength($name, $value);
                }
            }
        }

        return $cost;
    }

    /**
     * Bytes the <g ...></g> wrapper takes, which unwrapping saves.
     */
    private function wrapperCost(GroupElement $group): int
    {
        $cost = \strlen('<g></g>');
        foreach ($group->getAttributes() as $name => $value) {
            $cost += $this->attributeLength($name, $value);
        }

        return $cost;
    }

    private function attributeLength(string $name, string $value): int
    {
        // A space, the name, =, two quotes and the value
        return \strlen($name) + \strlen($value) + 4;
    }

    private function propagateAttributes(GroupElement $group): void
    {
        $attributes = $group->getAttributes();

        if (empty($attributes)) {
            return;
        }

        foreach ($group->getChildren() as $child) {
            foreach ($attributes as $name => $value) {
                assert(in_array($name, self::PROPAGATABLE_ATTRIBUTES, true));

                if (!$child->hasAttribute($name)) {
                    $child->setAttribute($name, $value);
                }
            }
        }
    }
}
