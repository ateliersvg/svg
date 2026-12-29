# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## 1.2.0 - 2026-12-29

### Added

- `PathAnalyzer::getSubpathAreas()`, the signed area of each contour in drawing order
- `Optimizer` option `keepInputWhenLarger` to retain the smaller input

### Changed

- Optimizer presets keep the input when optimization increases the document size
- Web and aggressive presets skip shape conversions that increase file size
- The SVG loader preserves `xlink:href` on `<use>` and `<textPath>`
- Both dumpers write each link attribute once and declare `xmlns:xlink` on the root

### Fixed

- `PathAnalyzer` measuring elliptical arcs as straight lines
- Length and bounds of smooth curves and relative paths
- Closing segments omitted from length and containment calculations
- Area and winding of paths with holes or multiple contours
- `Path::reverse()` and `Data::reverse()` flattening curves and joining contours
- `MergePathsPass` shifting paths that start with a relative `m`
- `ShapeFactory::polyline()` and `polygonFromPoints()` with sparse array keys
- Group collapse changing paint order or dropping inherited attributes
- Opacity and `vector-effect` applied to the wrong elements after group optimization
- Stroke scaling after transform conversion
- Reversed dash patterns on circles and ellipses converted to paths
- Default attribute cleanup treating `stroke-width="10"` as `1`
- `ConvertColorsPass` rewriting RGB colors with `convertRgb: false`
- Empty `<defs>` left behind after optimization
- Group removal increasing file size by duplicating attributes on children
- `clone()` and `cloneDeep()` restoring attributes removed from the original element
- Namespace declarations lost on attributes such as `inkscape:label`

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
