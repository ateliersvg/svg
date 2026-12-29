<h1 align="center">
  <img src=".github/atelier-svg.svg" alt="Atelier SVG">
</h1>

<p align="center">A complete SVG toolkit for PHP.</p>

<p align="center">
  <img alt="PHP Version" src="https://img.shields.io/badge/PHP-8.3%2B-5a8dee?labelColor=14141c">
  <img alt="Version" src="https://img.shields.io/packagist/v/atelier/svg?label=Version&labelColor=14141c&color=5a8dee">
  <img alt="Tests" src="https://img.shields.io/github/actions/workflow/status/ateliersvg/svg/ci.yml?branch=main&label=Tests&labelColor=14141c&color=5a8dee">
  <img alt="PHPUnit" src="https://img.shields.io/badge/PHPUnit-12%20%7C%2013-5a8dee?labelColor=14141c">
  <img alt="PHPStan" src="https://img.shields.io/badge/PHPStan-max-5a8dee?labelColor=14141c">
  <img alt="License" src="https://img.shields.io/badge/License-MIT-5a8dee?labelColor=14141c">
</p>

Build an SVG from scratch or load an existing file into a tree of typed PHP objects.<br>
Compose drawings, measure Bézier curves, morph shapes and optimize SVG for the web.

```php
use Atelier\Svg\Svg;

Svg::load('logo.svg')
    ->optimizeWeb()
    ->save('logo.min.svg');
```

**[Queries](#queries) · [Paths](#paths) · [Clipping](#clipping) ·
[Accessibility](#accessibility) · [Composition](#composition) · [Optimization](#optimization) · [Animation](#animation)**

## Installation

```bash
composer require atelier/svg
```

Requires PHP 8.3 or later with the DOM and XML extensions (`ext-dom`, `ext-xml`).
Editing and optimization run entirely in PHP.

## Editing

### Queries

Select paths by class in PHP, then highlight trails longer than five kilometers in `map.svg`.

<details>
<summary>Sample map.svg for the examples below</summary>

```xml
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 120">
  <defs>
    <circle id="pin" r="5" fill="#14141c"/>
  </defs>
  <g id="trails" fill="none" stroke="#64748b" stroke-width="2">
    <path id="ridge" class="trail" data-km="8" d="M10 100 L50 80.2 L90 60 L130 40.1 L170 20"/>
    <path id="lake" class="trail" data-km="3" d="M10 100 Q110 120 170 20"/>
  </g>
  <use id="summit" href="#pin" x="170" y="20"/>
</svg>
```

</details>

```php
$map = Svg::load('map.svg');

$map
    ->querySelectorAll('.trail')
    ->where('data-km', '>', 5)
    ->stroke('#b45309')
    ->addClass('long');

$map->save('long-trails.svg');
```

Only `#ridge` matches. Use `querySelector()` for a single element or
`Svg::fromString()` to load markup. See [Selectors](docs/elements/selectors.md)
and [Collections](docs/elements/collections.md).

### Paths

Reduce the ridge from five points to two and measure the result.

```php
use Atelier\Svg\Path\Path;
use Atelier\Svg\Svg;

$map = Svg::load(__DIR__.'/map.svg');
$ridge = $map->querySelector('#ridge');

$data = $ridge?->getAttribute('d') ?? throw new RuntimeException('Missing ridge path');
$path = Path::parse($data)
    ->simplify(tolerance: 0.5);

$ridge->setAttribute('d', $path->toString());
$map->save(__DIR__.'/simplified.svg');

$length = $path->getLength();
$midpoint = $path->getPointAtLength($length / 2);
```

The midpoint is `(90, 60)`. Use `reverse()` to follow the route in the opposite direction.

For a frame with oppositely wound contours, `getArea()` subtracts the hole.
Use `getSubpathAreas()` to inspect each contour separately.

```php
use Atelier\Svg\Path\PathAnalyzer;

$frame = Path::parse('M0 0 H100 V100 H0 Z M25 25 V75 H75 V25 Z');
$areas = (new PathAnalyzer($frame->getData()))
    ->getSubpathAreas(); // [10000, -2500]
```

- [Simplify](docs/path/simplification.md) with Ramer-Douglas-Peucker, Visvalingam-Whyatt or collinear point removal.
- [Measure](docs/path/analysis.md) length, area and bounding boxes, or test whether a point lies inside a path.
- [Transform](docs/path/transforms.md) paths with `translate()`, `rotate()` and `scale()`.
- [Compare](docs/path/analysis.md#pathdistance) outlines with `hausdorffDistance()` or `frechetDistance()`.

### Clipping

Show only the part of the trails inside a circular window. The summit marker sits
outside the group, so it remains visible even beyond the window.

```php
use Atelier\Svg\Element\Clipping\ClipPathElement;
use Atelier\Svg\Element\Shape\CircleElement;
use Atelier\Svg\Element\Structural\DefsElement;
use Atelier\Svg\Element\Structural\GroupElement;
use Atelier\Svg\Svg;

$map = Svg::load(__DIR__.'/map.svg');

$defs = $map->querySelector('defs');
$trails = $map->querySelector('#trails');

if (!$defs instanceof DefsElement || !$trails instanceof GroupElement) {
    throw new RuntimeException('Expected definitions and a group of trails');
}

$clip = (new ClipPathElement())
    ->setId('window')
    ->appendChild(CircleElement::create(100, 60, 50));

$defs->appendChild($clip);
$trails->setClipPath('window');

$map->save(__DIR__.'/detail.svg');
```

`setClipPath('window')` writes `clip-path="url(#window)"`. The path coordinates stay
unchanged. For a gradual fade, define a `MaskElement` and reference its ID with
`setMask()`. See [Clipping and masking](docs/elements/clipping.md).

## Accessibility

The sample map has no title. Its `<use>` marker has neither a role nor a text
alternative. Audit the file, describe the routes and label the marker.

```php
use Atelier\Svg\Svg;

$map = Svg::load(__DIR__.'/map.svg');
$document = $map->getDocument();
$before = $document->checkAccessibility();

$document
    ->setTitle('Trails to the summit')
    ->setDescription('The ridge route is 8 km. The lake route is 3 km.')
    ->improveAccessibility();

$map
    ->querySelector('#summit')
    ?->setAttribute('aria-label', 'Summit, 1,840 meters');

$after = $document->checkAccessibility();
printf("%d issues before, %d after\n", count($before), count($after));

$map->save(__DIR__.'/accessible.svg');
```

This prints `3 issues before, 0 after`. Here `improveAccessibility()` adds
`role="img"` to the marker. You supply the text that explains the map.
Each finding includes a severity and a message, so you can report individual
issues in a build. See the [accessibility guide](docs/guides/accessibility.md)
and [API reference](docs/elements/accessibility.md).

## Composition

### Shapes

Create a new document and use the result as a CSS background.

```php
use Atelier\Svg\Svg;

$uri = Svg::create(120, 120)
    ->circle(60, 60, 50)
    ->fill('#5a8dee')
    ->toDataUri();
```

Use `toString()` for inline SVG or `savePretty()` for a readable file.
See [Elements](docs/elements/overview.md) and [Styling](docs/styling/overview.md).

### Icon sprites

Combine two files into one sprite. Reference the symbols as `#dot` and `#square`
with `<use>`.

```php
use Atelier\Svg\Document;
use Atelier\Svg\Document\MergeStrategy;
use Atelier\Svg\Svg;

$dot = Svg::load('dot.svg')
    ->getDocument();

$square = Svg::load('square.svg')
    ->getDocument();

$sprite = Document::merge([$dot, $square], [
    'strategy' => MergeStrategy::SYMBOLS,
    'symbol_ids' => ['dot', 'square'],
]);

Svg::fromDocument($sprite)
    ->save('icons.svg');
```

You can also [import elements or arrange drawings in a grid](docs/guides/merge-documents.md).
See [Sprites and symbols](docs/guides/sprites-and-symbols.md) for reusing the result.

## Validation

Call `$document->validate()` on the document returned by `$map->getDocument()`.
The report lists validation issues. Use `findBrokenReferences()` and
`findCircularReferences()` to inspect links. To change the document, `autoFix()`
removes attributes with broken references and renames duplicate IDs. Review the
changes and validate again. See [Validation](docs/document/validation.md).

## Sanitization

The default profile removes scripts, event handlers and JavaScript URLs. The strict
profile also removes `<foreignObject>` elements.

```php
use Atelier\Svg\Sanitizer\SanitizeProfile;
use Atelier\Svg\Svg;

$cleaned = Svg::fromString($upload)
    ->sanitize(SanitizeProfile::STRICT)
    ->toString();
```

The permissive profile retains event handlers. External references may remain even
in strict mode. See [Sanitization](docs/document/sanitization.md) for profile details.

## Optimization

All four presets keep the original document if optimization would make it larger.

`optimize()` balances size and detail, `optimizeWeb()`
prepares web assets, and `optimizeAggressive()` favors smaller files.
`optimizeSafe()` applies conservative changes but can still remove unused definitions.

```php
use Atelier\Svg\Svg;

Svg::load('icon.svg')
    ->optimizeSafe()
    ->save('icon.min.svg');
```

Inspect opportunities with `$document->analyze()`. For a custom pipeline, pass an ordered
list to `optimizeWith()`. Choose from 47 built-in pass classes or implement
`OptimizerPassInterface`. See [Optimization](docs/optimization/overview.md).

## Animation

Interpolate between two shapes, whatever their segment counts, and export the result as SMIL,
CSS keyframes, JavaScript, Web Animations API code or a sprite sheet.

```php
use Atelier\Svg\Morphing\Morph;
use Atelier\Svg\Path\PathParser;

$parser = new PathParser();
$frames = Morph::frames(
    $parser->parse('M 0 0 L 100 0 L 100 100 L 0 100 Z'),
    $parser->parse('M 50 0 L 100 50 L 50 100 L 0 50 Z'),
    60,
    'ease-in-out',
);
```

See [Morphing](docs/morphing/overview.md).

## Documentation

- [Load and edit an SVG file](docs/quick-start.md)
- [Build shapes and text](docs/elements/overview.md)
- [Style elements](docs/styling/overview.md)
- [Work with paths](docs/path/overview.md)
- [Choose an optimization preset](docs/optimization/overview.md)
- [Animate shapes](docs/morphing/overview.md)
- [Browse the guides](docs/guides/overview.md)

[Full documentation](https://ateliersvg.com/svg/)

## Contributing

[Report a bug or suggest a feature](https://github.com/ateliersvg/svg/issues/new)
or [open a pull request](https://github.com/ateliersvg/svg/pulls).

Run the checks before submitting a change.

```bash
composer qa
```

Please add tests for your changes and update the documentation where needed.

## License

Atelier SVG is released under the [MIT License](LICENSE).
