<?php

declare(strict_types=1);

namespace Atelier\Svg\Tests\Optimizer\Pass;

use Atelier\Svg\Document;
use Atelier\Svg\Element\PathElement;
use Atelier\Svg\Element\Structural\GroupElement;
use Atelier\Svg\Element\SvgElement;
use Atelier\Svg\Loader\DomLoader;
use Atelier\Svg\Optimizer\Pass\CollapseGroupsPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CollapseGroupsPass::class)]
final class CollapseGroupsPassTest extends TestCase
{
    public function testCollapsedChildrenKeepTheirSiblingOrderAndParents(): void
    {
        $svg = new SvgElement();
        $before = new PathElement();
        $firstGroup = new GroupElement();
        $nestedGroup = new GroupElement();
        $first = new PathElement();
        $between = new PathElement();
        $secondGroup = new GroupElement();
        $second = new PathElement();
        $after = new PathElement();
        $nestedGroup->appendChild($first);
        $firstGroup->appendChild($nestedGroup);
        $secondGroup->appendChild($second);
        $svg->appendChild($before)->appendChild($firstGroup)->appendChild($between)
            ->appendChild($secondGroup)->appendChild($after);

        (new CollapseGroupsPass())->optimize(new Document($svg));

        $this->assertSame([$before, $first, $between, $second, $after], $svg->getChildren());
        foreach ($svg->getChildren() as $child) {
            $this->assertSame($svg, $child->getParent());
        }
        foreach ([$firstGroup, $nestedGroup, $secondGroup] as $group) {
            $this->assertNull($group->getParent());
            $this->assertSame([], $group->getChildren());
        }
    }

    public function testGetName(): void
    {
        $pass = new CollapseGroupsPass();

        $this->assertSame('collapse-groups', $pass->getName());
    }

    public function testOptimizeEmptyDocument(): void
    {
        $pass = new CollapseGroupsPass();
        $document = new Document();

        $pass->optimize($document);

        $this->assertNull($document->getRootElement());
    }

    public function testRemoveEmptyGroup(): void
    {
        $pass = new CollapseGroupsPass();
        $svg = new SvgElement();
        $emptyGroup = new GroupElement();

        $svg->appendChild($emptyGroup);
        $document = new Document($svg);

        $this->assertCount(1, $svg->getChildren());

        $pass->optimize($document);

        $this->assertCount(0, $svg->getChildren());
    }

    public function testRemoveMultipleEmptyGroups(): void
    {
        $pass = new CollapseGroupsPass();
        $svg = new SvgElement();
        $emptyGroup1 = new GroupElement();
        $emptyGroup2 = new GroupElement();
        $path = new PathElement();

        $svg->appendChild($emptyGroup1);
        $svg->appendChild($path);
        $svg->appendChild($emptyGroup2);

        $document = new Document($svg);

        $this->assertCount(3, $svg->getChildren());

        $pass->optimize($document);

        $this->assertCount(1, $svg->getChildren());
        $this->assertSame($path, $svg->getChildren()[0]);
    }

    public function testCollapseGroupWithOneChild(): void
    {
        $pass = new CollapseGroupsPass();
        $svg = new SvgElement();
        $group = new GroupElement();
        $path = new PathElement();

        $svg->appendChild($group);
        $group->appendChild($path);

        $document = new Document($svg);

        $this->assertCount(1, $svg->getChildren());
        $this->assertCount(1, $group->getChildren());

        $pass->optimize($document);

        $this->assertCount(1, $svg->getChildren());
        $this->assertSame($path, $svg->getChildren()[0]);
    }

    public function testPreserveGroupWithMultipleChildren(): void
    {
        $pass = new CollapseGroupsPass();
        $svg = new SvgElement();
        $group = new GroupElement();
        $path1 = new PathElement();
        $path2 = new PathElement();

        $svg->appendChild($group);
        $group->appendChild($path1);
        $group->appendChild($path2);

        $document = new Document($svg);

        $this->assertCount(1, $svg->getChildren());
        $this->assertCount(2, $group->getChildren());

        $pass->optimize($document);

        // Group should be preserved because it has multiple children
        $this->assertCount(1, $svg->getChildren());
        $this->assertSame($group, $svg->getChildren()[0]);
        $this->assertCount(2, $group->getChildren());
    }

    public function testMergeGroupAttributesIntoChild(): void
    {
        $pass = new CollapseGroupsPass();
        $svg = new SvgElement();
        $group = new GroupElement();
        $path = new PathElement();

        $group->setAttribute('fill', 'red');
        $group->setAttribute('stroke', 'blue');

        $svg->appendChild($group);
        $group->appendChild($path);

        $document = new Document($svg);

        $pass->optimize($document);

        $this->assertCount(1, $svg->getChildren());
        $this->assertSame($path, $svg->getChildren()[0]);
        $this->assertSame('red', $path->getAttribute('fill'));
        $this->assertSame('blue', $path->getAttribute('stroke'));
    }

    public function testPreserveChildAttributesWhenMerging(): void
    {
        $pass = new CollapseGroupsPass();
        $svg = new SvgElement();
        $group = new GroupElement();
        $path = new PathElement();

        $group->setAttribute('fill', 'red');
        $path->setAttribute('fill', 'blue');

        $svg->appendChild($group);
        $group->appendChild($path);

        $document = new Document($svg);

        $pass->optimize($document);

        // Child's fill should be preserved, not overwritten by group's fill
        $this->assertSame('blue', $path->getAttribute('fill'));
    }

    public function testMergeTransformAttributes(): void
    {
        $pass = new CollapseGroupsPass();
        $svg = new SvgElement();
        $group = new GroupElement();
        $path = new PathElement();

        $group->setAttribute('transform', 'translate(10, 20)');

        $svg->appendChild($group);
        $group->appendChild($path);

        $document = new Document($svg);

        $pass->optimize($document);

        $this->assertCount(1, $svg->getChildren());
        $this->assertSame($path, $svg->getChildren()[0]);
        $this->assertSame('translate(10, 20)', $path->getAttribute('transform'));
    }

    public function testCombineTransformAttributes(): void
    {
        $pass = new CollapseGroupsPass();
        $svg = new SvgElement();
        $group = new GroupElement();
        $path = new PathElement();

        $group->setAttribute('transform', 'translate(10, 20)');
        $path->setAttribute('transform', 'scale(2)');

        $svg->appendChild($group);
        $group->appendChild($path);

        $document = new Document($svg);

        $pass->optimize($document);

        $this->assertCount(1, $svg->getChildren());
        $this->assertSame($path, $svg->getChildren()[0]);
        // Group transform is applied first, then child transform
        $this->assertSame('translate(10, 20) scale(2)', $path->getAttribute('transform'));
    }

    public function testCollapseNestedEmptyGroups(): void
    {
        $pass = new CollapseGroupsPass();
        $svg = new SvgElement();
        $outerGroup = new GroupElement();
        $innerGroup = new GroupElement();

        $svg->appendChild($outerGroup);
        $outerGroup->appendChild($innerGroup);

        $document = new Document($svg);

        $this->assertCount(1, $svg->getChildren());

        $pass->optimize($document);

        // Both groups should be removed because they're empty
        $this->assertCount(0, $svg->getChildren());
    }

    public function testCollapseNestedSingleChildGroups(): void
    {
        $pass = new CollapseGroupsPass();
        $svg = new SvgElement();
        $outerGroup = new GroupElement();
        $innerGroup = new GroupElement();
        $path = new PathElement();

        $svg->appendChild($outerGroup);
        $outerGroup->appendChild($innerGroup);
        $innerGroup->appendChild($path);

        $document = new Document($svg);

        $this->assertCount(1, $svg->getChildren());

        $pass->optimize($document);

        // Both groups should be collapsed, leaving just the path
        $this->assertCount(1, $svg->getChildren());
        $this->assertSame($path, $svg->getChildren()[0]);
    }

    /**
     * A group whose attributes cannot move onto its only child stays.
     */
    #[DataProvider('groupsThatMustStay')]
    public function testKeepGroupWhoseAttributesCannotMoveToTheChild(string $markup): void
    {
        $document = (new DomLoader())->loadFromString('<svg xmlns="http://www.w3.org/2000/svg">'.$markup.'</svg>');
        $root = $document->getRootElement();
        $this->assertNotNull($root);

        (new CollapseGroupsPass())->optimize($document);

        $this->assertContains('g', array_map(static fn ($child): string => $child->getTagName(), $root->getChildren()));
    }

    /** @return iterable<string, array{string}> */
    public static function groupsThatMustStay(): iterable
    {
        yield 'style on both' => ['<g style="display:none"><circle r="5" style="fill:none;stroke:red"/></g>'];
        yield 'group style overriding a child attribute' => ['<g style="fill:red"><rect width="5" height="5" fill="blue"/></g>'];
        yield 'opacity on both' => ['<g opacity="0.5"><rect width="5" height="5" opacity="0.5"/></g>'];
        yield 'referenced id on both' => ['<g id="layer"><rect id="box" width="5" height="5"/></g><use href="#layer"/>'];
        yield 'clip-path over a transformed child' => ['<g clip-path="url(#c)"><rect width="5" height="5" transform="scale(2)"/></g>'];
        yield 'class on both with a stylesheet' => ['<style>.hidden{display:none}</style><g class="hidden"><rect class="box" width="5" height="5"/></g>'];
        yield 'display none over a displayed child' => ['<g display="none"><rect width="5" height="5" display="inline"/></g>'];
        yield 'child inheriting explicitly' => ['<g fill="red"><rect width="5" height="5" fill="inherit"/></g>'];
    }

    public function testCollapseGroupWhenTheChildOverridesAnInheritedProperty(): void
    {
        $document = (new DomLoader())->loadFromString(
            '<svg xmlns="http://www.w3.org/2000/svg"><g id="layer" class="a" display="inline" fill="red" stroke="blue"><rect id="box" class="b" display="inline" width="5" height="5" fill="blue"/></g></svg>'
        );
        $root = $document->getRootElement();
        $this->assertNotNull($root);

        (new CollapseGroupsPass())->optimize($document);

        $child = $root->getChildren()[0];
        $this->assertSame('rect', $child->getTagName());
        $this->assertSame('box', $child->getAttribute('id'));
        $this->assertSame('blue', $child->getAttribute('fill'));
        $this->assertSame('blue', $child->getAttribute('stroke'));
    }
}
