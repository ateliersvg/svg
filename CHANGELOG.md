# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## Unreleased

### Added

- `Optimizer` option `keepInputWhenLarger`, which keeps the input content when the passes leave the document larger
- `PathAnalyzer::getSubpathAreas()`, the signed area of each subpath

### Changed

- Loader keeps `xlink:href` as loaded on `<use>` and `<textPath>` instead of also copying it into `href`; read it with `getAttribute('xlink:href')` or `getHref()`
- Dumpers write `href` and `xlink:href` under the name the document holds, each once, with a single `xmlns:xlink` on the root
- Preset optimization (`Svg::optimize*()`, `Document::optimize()`, `Optimizer::forDocument()`) keeps the input when the result is larger
- `web` and `aggressive` presets run `ConvertShapeToPathPass` with `allowExpansion: false`, leaving a shape alone when its path would be longer
- `ConvertShapeToPathPass` with `allowExpansion: false` measures the path data as `ConvertPathDataPass` writes it, not in its long form

### Fixed

- Keep paths starting with a relative move (`m`) in place when `MergePathsPass` appends them to another path.
- Group collapse changing the painting order of siblings
- Default-attribute cleanup removing significant integer zeroes, including treating `stroke-width="10"` as the default width of `1`
- Attribute hoisting moving per-element opacity onto a group and changing overlapping transparency
- Transform conversion losing stroke scaling; retain transforms when rendering context cannot be preserved by coordinate changes alone
- `ConvertColorsPass` ignoring `convertRgb: false` and converting `rgb()` and `rgba()` colors anyway
- Circles and ellipses converted to paths drawn counterclockwise, reversing their dash pattern
- Empty `<defs/>` left in optimized output once its definitions or its unused id were removed
- `RemoveEmptyGroupsPass` unwrapping a group whose attributes take more bytes once copied onto every child
- `clone()` and `cloneDeep()` adding constructor defaults the original no longer carried: `version` and `xmlns` on `<svg>`, `type` on `<style>` and `<script>`
- `CollapseGroupsPass` dropping group attributes the child also carries, such as a `style` holding `display:none`, a non-inherited `opacity` or a referenced `id`
- `RemoveEmptyGroupsPass` unwrapping a group with `opacity` or `vector-effect`, losing the group opacity over children with their own and applying `vector-effect` to children
- Prefixed attributes such as `inkscape:label` or `foo:bar` written without their `xmlns:` declaration; the loader now keeps the declaration of each prefix an attribute uses on the root element
- `PathAnalyzer` measuring an elliptical arc as the straight line between its endpoints: `getLength()`, `getPointAtLength()`, `getBoundingBox()`, `getVertices()` and `containsPoint()` now follow the ellipse, so a circle of radius 60 drawn with four arcs measures 376.99 instead of 339.41
- `PathAnalyzer` ignoring the reflected control point of `S` and `T`: an `S` took the current point as its first control point and a `T` was measured as a straight line, so both measured shorter than the `C` or `Q` they stand for
- `PathAnalyzer` reading relative commands as absolute ones: `M0 0 l10 0 l0 10` measured 24.14 instead of 20, and every measurement of a path written with lowercase commands was off
- `PathAnalyzer` ignoring `Z`: the closing segment was not measured, the pen stayed on the last point, and `containsPoint()` joined every subpath into one contour, so a donut held no point
- `Path::getArea()` applying the shoelace formula to the sampled vertices of every subpath joined into one polygon: a donut measured 5625 instead of 7500, and curves and arcs lost the area outside their sampled points
- `Path::reverse()` keeping only moveto and lineto points: curves and arcs came back as straight lines, `H`, `V` and relative commands were dropped, and several subpaths were joined into one
- `ShapeFactory::polyline()` and `polygonFromPoints()` reading the array keys instead of the order of the points: an array whose first key is not 0, such as the result of `array_filter()`, threw a `LogicException`
- `Data::reverse()` turning arcs, `H`, `V` and `T` into straight lines, joining subpaths into one, and replacing `Z` with a line, so a closed path came back open
- `Path::isClockwise()` reading the shoelace sum of every subpath joined into one polygon, so two contours drawn the same way could read as the opposite winding

## 1.1.0 - 2026-09-19

### Added

- `SimplifyPathPass` relative tolerance, a ceiling expressed as a fraction of the drawing span
- `SimplifyPathPass::resolveTolerance()`, the tolerance a given document resolves to

### Changed

- Optimizer presets bound their simplification tolerance by the drawing span

### Fixed

- Minified arc flags in SVG path data
- Adjacent SVG path numbers without separators
- `fill="#fff"` read as a reference to an element with the id `fff`
- `RemoveEmptyElementsPass` dropping a `<text>` or a `<style>` that held text
- Presets flattening shapes drawn on a small grid
- Paths written with relative commands mangled by the simplifier
- Elliptical arcs wrong under rotation, skew, non-uniform scale or reflection
- Path data drifting along a subpath when the optimizer rounded relative coordinates
- Optimizer presets inflating a document by copying a group's inherited attributes onto every child
- `Document::toString()` returning an empty `<svg/>`

## 1.0.0 - 2026-05-20

### Added

- Fluent facade for creating, loading and exporting SVG
- SVG 1.1 elements: shapes, text, groups, symbols, markers, defs, use
- CSS-like selectors and element collections with batch operations
- Path builder covering every SVG path command
- Path analysis: length, bounding box, point containment, distance metrics
- Filter primitives through `FilterBuilder`
- Linear and radial gradients through `GradientBuilder`
- Patterns, clipping paths and masks
- SMIL animation through `AnimationBuilder`
- Optimization passes with four presets: default, aggressive, safe, accessible
- `ConvertPathDataPass`, per-segment absolute and relative comparison with L-to-H/V shorthand
- `ConvertPathDataPass` curve optimizations: C-to-Q, C-to-S, Q-to-T, compact arc flags
- `MergeStylesPass` minifies CSS with a single `<style>` element and drops `type="text/css"`
- `PathUtils::toAbsolute()` and `toRelative()` across all ten path segment types
- Sanitization with three profiles: strict, default, permissive
- Document validation with configurable profiles
- Accessibility checking and auto-improvement
- Shape morphing with easing, exported to SMIL, CSS or JS
- Document merging: append, side-by-side, stacked, grid, symbols
- Transform parsing and manipulation
