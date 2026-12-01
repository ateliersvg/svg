<?php

declare(strict_types=1);

namespace Atelier\Svg\Path;

use Atelier\Svg\Geometry\BoundingBox;
use Atelier\Svg\Geometry\Point;
use Atelier\Svg\Path\Segment\ArcTo;
use Atelier\Svg\Path\Segment\ClosePath;
use Atelier\Svg\Path\Segment\CurveTo;
use Atelier\Svg\Path\Segment\HorizontalLineTo;
use Atelier\Svg\Path\Segment\LineTo;
use Atelier\Svg\Path\Segment\MoveTo;
use Atelier\Svg\Path\Segment\QuadraticCurveTo;
use Atelier\Svg\Path\Segment\SmoothCurveTo;
use Atelier\Svg\Path\Segment\SmoothQuadraticCurveTo;
use Atelier\Svg\Path\Segment\VerticalLineTo;

/**
 * Analyzes SVG paths to extract geometric information.
 *
 * Provides methods for calculating path length, points at specific lengths,
 * bounding boxes, and other geometric properties.
 */
final readonly class PathAnalyzer
{
    /**
     * The path with every relative command resolved against the current point.
     */
    private Data $pathData;

    public function __construct(Data $pathData)
    {
        $this->pathData = PathUtils::toAbsolute($pathData);
    }

    /**
     * Calculates the approximate total length of the path.
     *
     * Note: For curves and arcs, this uses numerical approximation with
     * adaptive subdivision for accuracy.
     */
    public function getLength(): float
    {
        $totalLength = 0;
        $currentPoint = new Point(0, 0);
        $subpathStart = $currentPoint;
        $smoothControls = $this->getSmoothControlPoints();

        foreach ($this->pathData->getSegments() as $index => $segment) {
            if ($segment instanceof MoveTo) {
                $currentPoint = $segment->getTargetPoint();
                $subpathStart = $currentPoint;
            } elseif ($segment instanceof ClosePath) {
                $totalLength += $currentPoint->distanceTo($subpathStart);
                $currentPoint = $subpathStart;
            } elseif ($segment instanceof LineTo) {
                $point = $segment->getTargetPoint();
                $dx = $point->x - $currentPoint->x;
                $dy = $point->y - $currentPoint->y;
                $totalLength += sqrt($dx * $dx + $dy * $dy);
                $currentPoint = $point;
            } elseif ($segment instanceof CurveTo) {
                $totalLength += $this->getCubicBezierLength(
                    $currentPoint,
                    $segment->getControlPoint1(),
                    $segment->getControlPoint2(),
                    $segment->getTargetPoint()
                );
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof QuadraticCurveTo) {
                $totalLength += $this->getQuadraticBezierLength(
                    $currentPoint,
                    $segment->getControlPoint(),
                    $segment->getTargetPoint()
                );
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof SmoothCurveTo) {
                $totalLength += $this->getCubicBezierLength(
                    $currentPoint,
                    $smoothControls[$index],
                    $segment->getControlPoint2(),
                    $segment->getTargetPoint()
                );
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof SmoothQuadraticCurveTo) {
                $totalLength += $this->getQuadraticBezierLength(
                    $currentPoint,
                    $smoothControls[$index],
                    $segment->getTargetPoint()
                );
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof ArcTo) {
                $totalLength += $this->getArcLength(
                    $currentPoint,
                    $segment
                );
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof HorizontalLineTo) {
                $point = new Point($segment->getX(), $currentPoint->y);
                $totalLength += abs($point->x - $currentPoint->x);
                $currentPoint = $point;
            } elseif ($segment instanceof VerticalLineTo) {
                $point = new Point($currentPoint->x, $segment->getY());
                $totalLength += abs($point->y - $currentPoint->y);
                $currentPoint = $point;
            }
        }

        return $totalLength;
    }

    /**
     * Gets the point at a specific length along the path.
     *
     * @param float $length The length along the path
     *
     * @return Point|null The point at that length, or null if the length exceeds the path
     */
    public function getPointAtLength(float $length): ?Point
    {
        $accumulatedLength = 0;
        $currentPoint = new Point(0, 0);
        $subpathStart = $currentPoint;
        $smoothControls = $this->getSmoothControlPoints();

        foreach ($this->pathData->getSegments() as $index => $segment) {
            if ($segment instanceof MoveTo) {
                $currentPoint = $segment->getTargetPoint();
                $subpathStart = $currentPoint;
            } elseif ($segment instanceof LineTo || $segment instanceof ClosePath) {
                $point = $segment instanceof ClosePath ? $subpathStart : $segment->getTargetPoint();
                $dx = $point->x - $currentPoint->x;
                $dy = $point->y - $currentPoint->y;
                $segmentLength = sqrt($dx * $dx + $dy * $dy);

                if ($accumulatedLength + $segmentLength >= $length) {
                    // The target length is within this segment
                    $remainingLength = $length - $accumulatedLength;
                    $ratio = $segmentLength > 0 ? $remainingLength / $segmentLength : 0;

                    return new Point(
                        $currentPoint->x + $dx * $ratio,
                        $currentPoint->y + $dy * $ratio
                    );
                }

                $accumulatedLength += $segmentLength;
                $currentPoint = $point;
            } elseif ($segment instanceof CurveTo || $segment instanceof SmoothCurveTo) {
                $controlPoint1 = $segment instanceof CurveTo ? $segment->getControlPoint1() : $smoothControls[$index];
                $segmentLength = $this->getCubicBezierLength(
                    $currentPoint,
                    $controlPoint1,
                    $segment->getControlPoint2(),
                    $segment->getTargetPoint()
                );

                if ($accumulatedLength + $segmentLength >= $length) {
                    $remainingLength = $length - $accumulatedLength;
                    $t = $segmentLength > 0 ? $remainingLength / $segmentLength : 0;

                    return $this->getCubicBezierPoint(
                        $currentPoint,
                        $controlPoint1,
                        $segment->getControlPoint2(),
                        $segment->getTargetPoint(),
                        $t
                    );
                }

                $accumulatedLength += $segmentLength;
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof QuadraticCurveTo || $segment instanceof SmoothQuadraticCurveTo) {
                $controlPoint = $segment instanceof QuadraticCurveTo ? $segment->getControlPoint() : $smoothControls[$index];
                $segmentLength = $this->getQuadraticBezierLength(
                    $currentPoint,
                    $controlPoint,
                    $segment->getTargetPoint()
                );

                if ($accumulatedLength + $segmentLength >= $length) {
                    $remainingLength = $length - $accumulatedLength;
                    $t = $segmentLength > 0 ? $remainingLength / $segmentLength : 0;

                    return $this->getQuadraticBezierPoint(
                        $currentPoint,
                        $controlPoint,
                        $segment->getTargetPoint(),
                        $t
                    );
                }

                $accumulatedLength += $segmentLength;
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof ArcTo) {
                // Walk the sampled arc so the distance is measured along the ellipse
                $previous = $currentPoint;
                foreach ($this->sampleArc($currentPoint, $segment) as $point) {
                    $chord = $previous->distanceTo($point);

                    if ($accumulatedLength + $chord >= $length) {
                        $ratio = $chord > 0 ? ($length - $accumulatedLength) / $chord : 0;

                        return new Point(
                            $previous->x + ($point->x - $previous->x) * $ratio,
                            $previous->y + ($point->y - $previous->y) * $ratio
                        );
                    }

                    $accumulatedLength += $chord;
                    $previous = $point;
                }

                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof HorizontalLineTo) {
                $point = new Point($segment->getX(), $currentPoint->y);
                $segmentLength = abs($point->x - $currentPoint->x);

                if ($accumulatedLength + $segmentLength >= $length) {
                    $remainingLength = $length - $accumulatedLength;
                    $ratio = $segmentLength > 0 ? $remainingLength / $segmentLength : 0;

                    return new Point(
                        $currentPoint->x + ($point->x - $currentPoint->x) * $ratio,
                        $currentPoint->y
                    );
                }

                $accumulatedLength += $segmentLength;
                $currentPoint = $point;
            } elseif ($segment instanceof VerticalLineTo) {
                $point = new Point($currentPoint->x, $segment->getY());
                $segmentLength = abs($point->y - $currentPoint->y);

                if ($accumulatedLength + $segmentLength >= $length) {
                    $remainingLength = $length - $accumulatedLength;
                    $ratio = $segmentLength > 0 ? $remainingLength / $segmentLength : 0;

                    return new Point(
                        $currentPoint->x,
                        $currentPoint->y + ($point->y - $currentPoint->y) * $ratio
                    );
                }

                $accumulatedLength += $segmentLength;
                $currentPoint = $point;
            } else {
                // For other segment types, approximate as line to target
                $point = $segment->getTargetPoint();
                if (null !== $point) {
                    $dx = $point->x - $currentPoint->x;
                    $dy = $point->y - $currentPoint->y;
                    $segmentLength = sqrt($dx * $dx + $dy * $dy);

                    if ($accumulatedLength + $segmentLength >= $length) {
                        $remainingLength = $length - $accumulatedLength;
                        $ratio = $segmentLength > 0 ? $remainingLength / $segmentLength : 0;

                        return new Point(
                            $currentPoint->x + $dx * $ratio,
                            $currentPoint->y + $dy * $ratio
                        );
                    }

                    $accumulatedLength += $segmentLength;
                    $currentPoint = $point;
                }
            }
        }

        return null;
    }

    /**
     * Calculates the bounding box of the path.
     *
     * For curves, includes control points and samples along the curve for accuracy.
     */
    public function getBoundingBox(): BoundingBox
    {
        $points = [];
        $currentPoint = new Point(0, 0);
        $subpathStart = $currentPoint;
        $smoothControls = $this->getSmoothControlPoints();

        foreach ($this->pathData->getSegments() as $index => $segment) {
            if ($segment instanceof MoveTo || $segment instanceof LineTo) {
                $point = $segment->getTargetPoint();
                $points[] = $point;
                $currentPoint = $point;

                if ($segment instanceof MoveTo) {
                    $subpathStart = $point;
                }
            } elseif ($segment instanceof ClosePath) {
                // The closing segment ends on a point already counted
                $currentPoint = $subpathStart;
            } elseif ($segment instanceof CurveTo || $segment instanceof SmoothCurveTo) {
                $controlPoint1 = $segment instanceof CurveTo ? $segment->getControlPoint1() : $smoothControls[$index];

                // Include control points and target point
                $points[] = $controlPoint1;
                $points[] = $segment->getControlPoint2();
                $points[] = $segment->getTargetPoint();

                // Sample points along the curve for better accuracy
                for ($t = 0; $t <= 1; $t += 0.1) {
                    $points[] = $this->getCubicBezierPoint(
                        $currentPoint,
                        $controlPoint1,
                        $segment->getControlPoint2(),
                        $segment->getTargetPoint(),
                        $t
                    );
                }

                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof QuadraticCurveTo || $segment instanceof SmoothQuadraticCurveTo) {
                $controlPoint = $segment instanceof QuadraticCurveTo ? $segment->getControlPoint() : $smoothControls[$index];

                // Include control point and target point
                $points[] = $controlPoint;
                $points[] = $segment->getTargetPoint();

                // Sample points along the curve
                for ($t = 0; $t <= 1; $t += 0.1) {
                    $points[] = $this->getQuadraticBezierPoint(
                        $currentPoint,
                        $controlPoint,
                        $segment->getTargetPoint(),
                        $t
                    );
                }

                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof ArcTo) {
                $points[] = $currentPoint;
                foreach ($this->sampleArc($currentPoint, $segment) as $point) {
                    $points[] = $point;
                }
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof HorizontalLineTo) {
                $point = new Point($segment->getX(), $currentPoint->y);
                $points[] = $point;
                $currentPoint = $point;
            } elseif ($segment instanceof VerticalLineTo) {
                $point = new Point($currentPoint->x, $segment->getY());
                $points[] = $point;
                $currentPoint = $point;
            } else {
                $point = $segment->getTargetPoint();
                if (null !== $point) {
                    $points[] = $point;
                    $currentPoint = $point;
                }
            }
        }

        if (empty($points)) {
            return new BoundingBox(0, 0, 0, 0);
        }

        return BoundingBox::fromPoints(...$points);
    }

    /**
     * Checks if a point is inside the path, using the even-odd rule.
     *
     * Each subpath is a closed contour of its sampled vertices, so a contour drawn inside
     * another one carves a hole.
     */
    public function containsPoint(Point $point): bool
    {
        // Cast a ray from the point to infinity and count the edges it crosses
        $intersections = 0;

        foreach ($this->getSubpathVertices() as $vertices) {
            $count = count($vertices);

            for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
                $vi = $vertices[$i];
                $vj = $vertices[$j];

                if ((($vi->y > $point->y) !== ($vj->y > $point->y))
                    && ($point->x < ($vj->x - $vi->x) * ($point->y - $vi->y) / ($vj->y - $vi->y) + $vi->x)) {
                    ++$intersections;
                }
            }
        }

        return ($intersections % 2) === 1;
    }

    /**
     * Gets all vertices (points) from the path.
     *
     * For curves, samples multiple points along the curve for better representation.
     *
     * @return array<Point>
     */
    public function getVertices(): array
    {
        return array_merge(...$this->getSubpathVertices());
    }

    /**
     * Gets the vertices of each subpath, a moveto or a closepath ending one.
     *
     * A drawing command after a closepath opens a subpath on the point the pen
     * returned to, the start of the closed one.
     *
     * @return list<list<Point>>
     */
    private function getSubpathVertices(): array
    {
        $subpaths = [];
        $vertices = [];
        $currentPoint = new Point(0, 0);
        $subpathStart = $currentPoint;
        $smoothControls = $this->getSmoothControlPoints();

        foreach ($this->pathData->getSegments() as $index => $segment) {
            if ($segment instanceof MoveTo) {
                if ([] !== $vertices) {
                    $subpaths[] = $vertices;
                }
                $vertices = [$segment->getTargetPoint()];
                $currentPoint = $segment->getTargetPoint();
                $subpathStart = $currentPoint;

                continue;
            }

            if ($segment instanceof ClosePath) {
                if ([] !== $vertices) {
                    $subpaths[] = $vertices;
                }
                $vertices = [];
                $currentPoint = $subpathStart;

                continue;
            }

            if ([] === $vertices && [] !== $subpaths) {
                $vertices[] = $currentPoint;
            }

            if ($segment instanceof LineTo) {
                $vertices[] = $segment->getTargetPoint();
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof CurveTo || $segment instanceof SmoothCurveTo) {
                $controlPoint1 = $segment instanceof CurveTo ? $segment->getControlPoint1() : $smoothControls[$index];

                // Sample points along the curve
                for ($t = 0.2; $t <= 1; $t += 0.2) {
                    $vertices[] = $this->getCubicBezierPoint(
                        $currentPoint,
                        $controlPoint1,
                        $segment->getControlPoint2(),
                        $segment->getTargetPoint(),
                        $t
                    );
                }
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof QuadraticCurveTo || $segment instanceof SmoothQuadraticCurveTo) {
                $controlPoint = $segment instanceof QuadraticCurveTo ? $segment->getControlPoint() : $smoothControls[$index];

                // Sample points along the curve
                for ($t = 0.2; $t <= 1; $t += 0.2) {
                    $vertices[] = $this->getQuadraticBezierPoint(
                        $currentPoint,
                        $controlPoint,
                        $segment->getTargetPoint(),
                        $t
                    );
                }
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof ArcTo) {
                foreach ($this->sampleArc($currentPoint, $segment) as $vertex) {
                    $vertices[] = $vertex;
                }
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof HorizontalLineTo) {
                $point = new Point($segment->getX(), $currentPoint->y);
                $vertices[] = $point;
                $currentPoint = $point;
            } elseif ($segment instanceof VerticalLineTo) {
                $point = new Point($currentPoint->x, $segment->getY());
                $vertices[] = $point;
                $currentPoint = $point;
            } else {
                $point = $segment->getTargetPoint();
                if (null !== $point) {
                    $vertices[] = $point;
                    $currentPoint = $point;
                }
            }
        }

        if ([] !== $vertices) {
            $subpaths[] = $vertices;
        }

        return $subpaths;
    }

    /**
     * Calculates the signed area of each subpath, in order.
     *
     * A subpath ends on a moveto or a closepath and is closed by a straight line back to
     * its start, as a fill closes it. Lines, curves and arcs each contribute the exact
     * area their geometry sweeps, so a circle drawn with arcs measures pi * r^2.
     *
     * The sign gives the winding, as in Path::isClockwise(): a contour drawn against the
     * one around it has the opposite sign, so summing the values subtracts it as a hole.
     *
     * @return list<float>
     */
    public function getSubpathAreas(): array
    {
        $areas = [];
        $twiceArea = 0.0;
        $open = false;
        $currentPoint = new Point(0, 0);
        $subpathStart = $currentPoint;
        $smoothControls = $this->getSmoothControlPoints();

        foreach ($this->pathData->getSegments() as $index => $segment) {
            if ($segment instanceof MoveTo || $segment instanceof ClosePath) {
                if ($open) {
                    $areas[] = ($twiceArea + $this->getLineTwiceArea($currentPoint, $subpathStart)) / 2;
                }

                $currentPoint = $segment instanceof MoveTo ? $segment->getTargetPoint() : $subpathStart;
                $subpathStart = $currentPoint;
                $twiceArea = 0.0;
                $open = false;

                continue;
            }

            $open = true;

            if ($segment instanceof CurveTo || $segment instanceof SmoothCurveTo) {
                $controlPoint1 = $segment instanceof CurveTo ? $segment->getControlPoint1() : $smoothControls[$index];
                $points = [$currentPoint, $controlPoint1, $segment->getControlPoint2(), $segment->getTargetPoint()];
                $twiceArea += $this->getCurveTwiceArea(
                    fn (float $t): Point => $this->getCubicBezierPoint(...$points, t: $t),
                    fn (float $t): Point => $this->getCubicBezierDerivative(...$points, t: $t),
                );
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof QuadraticCurveTo || $segment instanceof SmoothQuadraticCurveTo) {
                $controlPoint = $segment instanceof QuadraticCurveTo ? $segment->getControlPoint() : $smoothControls[$index];
                $points = [$currentPoint, $controlPoint, $segment->getTargetPoint()];
                $twiceArea += $this->getCurveTwiceArea(
                    fn (float $t): Point => $this->getQuadraticBezierPoint(...$points, t: $t),
                    fn (float $t): Point => $this->getQuadraticBezierDerivative(...$points, t: $t),
                );
                $currentPoint = $segment->getTargetPoint();
            } elseif ($segment instanceof ArcTo) {
                $twiceArea += $this->getArcTwiceArea($currentPoint, $segment);
                $currentPoint = $segment->getTargetPoint();
            } else {
                if ($segment instanceof HorizontalLineTo) {
                    $point = new Point($segment->getX(), $currentPoint->y);
                } elseif ($segment instanceof VerticalLineTo) {
                    $point = new Point($currentPoint->x, $segment->getY());
                } else {
                    $point = $segment->getTargetPoint() ?? $currentPoint;
                }

                $twiceArea += $this->getLineTwiceArea($currentPoint, $point);
                $currentPoint = $point;
            }
        }

        if ($open) {
            $areas[] = ($twiceArea + $this->getLineTwiceArea($currentPoint, $subpathStart)) / 2;
        }

        return $areas;
    }

    /**
     * Gets the center point of the path's bounding box.
     */
    public function getCenter(): Point
    {
        return $this->getBoundingBox()->getCenter();
    }

    /**
     * Resolves the implicit control point of every S and T segment, by segment index.
     *
     * An S reflects the second control point of a preceding C or S about the current
     * point, and a T reflects the control point of a preceding Q or T. After any other
     * segment the implicit control point is the current point itself.
     *
     * @return array<Point>
     */
    private function getSmoothControlPoints(): array
    {
        $controls = [];
        $currentPoint = new Point(0, 0);
        $subpathStart = $currentPoint;
        $previousCubic = null;
        $previousQuadratic = null;

        foreach ($this->pathData->getSegments() as $index => $segment) {
            $cubic = null;
            $quadratic = null;

            if ($segment instanceof CurveTo) {
                $cubic = $segment->getControlPoint2();
            } elseif ($segment instanceof SmoothCurveTo) {
                $controls[$index] = null === $previousCubic ? $currentPoint : $this->reflect($previousCubic, $currentPoint);
                $cubic = $segment->getControlPoint2();
            } elseif ($segment instanceof QuadraticCurveTo) {
                $quadratic = $segment->getControlPoint();
            } elseif ($segment instanceof SmoothQuadraticCurveTo) {
                $quadratic = null === $previousQuadratic ? $currentPoint : $this->reflect($previousQuadratic, $currentPoint);
                $controls[$index] = $quadratic;
            }

            if ($segment instanceof HorizontalLineTo) {
                $currentPoint = new Point($segment->getX(), $currentPoint->y);
            } elseif ($segment instanceof VerticalLineTo) {
                $currentPoint = new Point($currentPoint->x, $segment->getY());
            } elseif ($segment instanceof ClosePath) {
                $currentPoint = $subpathStart;
            } elseif (null !== $segment->getTargetPoint()) {
                $currentPoint = $segment->getTargetPoint();
            }

            if ($segment instanceof MoveTo) {
                $subpathStart = $currentPoint;
            }

            $previousCubic = $cubic;
            $previousQuadratic = $quadratic;
        }

        return $controls;
    }

    /**
     * Reflects a point about a center.
     */
    private function reflect(Point $point, Point $center): Point
    {
        return new Point(2 * $center->x - $point->x, 2 * $center->y - $point->y);
    }

    /**
     * Calculates the length of a cubic Bezier curve using adaptive subdivision.
     *
     * @param Point $p0 Start point
     * @param Point $p1 First control point
     * @param Point $p2 Second control point
     * @param Point $p3 End point
     *
     * @return float The approximate length
     */
    private function getCubicBezierLength(Point $p0, Point $p1, Point $p2, Point $p3): float
    {
        // Use adaptive subdivision with multiple samples
        $steps = 20;
        $length = 0.0;
        $prevPoint = $p0;

        for ($i = 1; $i <= $steps; ++$i) {
            $t = $i / $steps;
            $point = $this->getCubicBezierPoint($p0, $p1, $p2, $p3, $t);
            $dx = $point->x - $prevPoint->x;
            $dy = $point->y - $prevPoint->y;
            $length += sqrt($dx * $dx + $dy * $dy);
            $prevPoint = $point;
        }

        return $length;
    }

    /**
     * Gets a point on a cubic Bezier curve at parameter t.
     *
     * @param Point $p0 Start point
     * @param Point $p1 First control point
     * @param Point $p2 Second control point
     * @param Point $p3 End point
     * @param float $t  Parameter (0 to 1)
     *
     * @return Point The point at parameter t
     */
    private function getCubicBezierPoint(Point $p0, Point $p1, Point $p2, Point $p3, float $t): Point
    {
        $t2 = $t * $t;
        $t3 = $t2 * $t;
        $mt = 1 - $t;
        $mt2 = $mt * $mt;
        $mt3 = $mt2 * $mt;

        return new Point(
            $mt3 * $p0->x + 3 * $mt2 * $t * $p1->x + 3 * $mt * $t2 * $p2->x + $t3 * $p3->x,
            $mt3 * $p0->y + 3 * $mt2 * $t * $p1->y + 3 * $mt * $t2 * $p2->y + $t3 * $p3->y
        );
    }

    /**
     * Calculates the length of a quadratic Bezier curve.
     *
     * @param Point $p0 Start point
     * @param Point $p1 Control point
     * @param Point $p2 End point
     *
     * @return float The approximate length
     */
    private function getQuadraticBezierLength(Point $p0, Point $p1, Point $p2): float
    {
        $steps = 20;
        $length = 0.0;
        $prevPoint = $p0;

        for ($i = 1; $i <= $steps; ++$i) {
            $t = $i / $steps;
            $point = $this->getQuadraticBezierPoint($p0, $p1, $p2, $t);
            $dx = $point->x - $prevPoint->x;
            $dy = $point->y - $prevPoint->y;
            $length += sqrt($dx * $dx + $dy * $dy);
            $prevPoint = $point;
        }

        return $length;
    }

    /**
     * Gets a point on a quadratic Bezier curve at parameter t.
     *
     * @param Point $p0 Start point
     * @param Point $p1 Control point
     * @param Point $p2 End point
     * @param float $t  Parameter (0 to 1)
     *
     * @return Point The point at parameter t
     */
    private function getQuadraticBezierPoint(Point $p0, Point $p1, Point $p2, float $t): Point
    {
        $t2 = $t * $t;
        $mt = 1 - $t;
        $mt2 = $mt * $mt;

        return new Point(
            $mt2 * $p0->x + 2 * $mt * $t * $p1->x + $t2 * $p2->x,
            $mt2 * $p0->y + 2 * $mt * $t * $p1->y + $t2 * $p2->y
        );
    }

    /**
     * Twice the signed area a straight segment sweeps about the origin.
     */
    private function getLineTwiceArea(Point $from, Point $to): float
    {
        return $from->x * $to->y - $to->x * $from->y;
    }

    /**
     * Twice the signed area a polynomial curve sweeps about the origin: the integral of
     * x dy - y dx, exact for a cubic through three-point Gauss-Legendre quadrature.
     *
     * @param \Closure(float): Point $point      The point at parameter t
     * @param \Closure(float): Point $derivative The derivative at parameter t
     */
    private function getCurveTwiceArea(\Closure $point, \Closure $derivative): float
    {
        $offset = sqrt(0.15);
        $sum = 0.0;

        foreach ([[0.5 - $offset, 5 / 18], [0.5, 8 / 18], [0.5 + $offset, 5 / 18]] as [$t, $weight]) {
            $p = $point($t);
            $d = $derivative($t);
            $sum += $weight * ($p->x * $d->y - $p->y * $d->x);
        }

        return $sum;
    }

    /**
     * Twice the signed area an elliptical arc sweeps about the origin.
     *
     * Integrating x dy - y dx along the center form gives rx * ry times the swept angle,
     * plus the terms the center offset adds between the two endpoints.
     */
    private function getArcTwiceArea(Point $start, ArcTo $arc): float
    {
        $end = $arc->getTargetPoint();
        $center = $this->getArcCenter($start, $arc);

        if (null === $center) {
            return $this->getLineTwiceArea($start, $end);
        }

        [$cx, $cy, $rx, $ry, , , $delta] = $center;

        return $rx * $ry * $delta + $cx * ($end->y - $start->y) - $cy * ($end->x - $start->x);
    }

    /**
     * Gets the derivative of a cubic Bezier curve at parameter t.
     */
    private function getCubicBezierDerivative(Point $p0, Point $p1, Point $p2, Point $p3, float $t): Point
    {
        $mt = 1 - $t;

        return new Point(
            3 * $mt * $mt * ($p1->x - $p0->x) + 6 * $mt * $t * ($p2->x - $p1->x) + 3 * $t * $t * ($p3->x - $p2->x),
            3 * $mt * $mt * ($p1->y - $p0->y) + 6 * $mt * $t * ($p2->y - $p1->y) + 3 * $t * $t * ($p3->y - $p2->y)
        );
    }

    /**
     * Gets the derivative of a quadratic Bezier curve at parameter t.
     */
    private function getQuadraticBezierDerivative(Point $p0, Point $p1, Point $p2, float $t): Point
    {
        return new Point(
            2 * (1 - $t) * ($p1->x - $p0->x) + 2 * $t * ($p2->x - $p1->x),
            2 * (1 - $t) * ($p1->y - $p0->y) + 2 * $t * ($p2->y - $p1->y)
        );
    }

    /**
     * Calculates the length of an elliptical arc along its sampled points.
     *
     * @param Point $start Start point
     * @param ArcTo $arc   Arc segment
     *
     * @return float The length, within 0.002 percent of the exact one
     */
    private function getArcLength(Point $start, ArcTo $arc): float
    {
        $length = 0.0;
        $previous = $start;

        foreach ($this->sampleArc($start, $arc) as $point) {
            $length += $previous->distanceTo($point);
            $previous = $point;
        }

        return $length;
    }

    /**
     * Samples an elliptical arc one degree of sweep at a time, from the first point after
     * the start through to the end point.
     *
     * @param Point $start Start point
     * @param ArcTo $arc   Arc segment
     *
     * @return list<Point>
     */
    private function sampleArc(Point $start, ArcTo $arc): array
    {
        $center = $this->getArcCenter($start, $arc);

        if (null === $center) {
            // SVG draws such an arc as a straight line to its end point
            return [$arc->getTargetPoint()];
        }

        [$cx, $cy, $rx, $ry, $phi, $theta, $delta] = $center;
        $cosPhi = cos($phi);
        $sinPhi = sin($phi);
        $steps = max(1, (int) ceil(abs(rad2deg($delta))));
        $points = [];

        for ($i = 1; $i < $steps; ++$i) {
            $angle = $theta + $delta * $i / $steps;
            $x = $rx * cos($angle);
            $y = $ry * sin($angle);
            $points[] = new Point(
                $cx + $cosPhi * $x - $sinPhi * $y,
                $cy + $sinPhi * $x + $cosPhi * $y
            );
        }

        // End exactly on the end point the path data gives
        $points[] = $arc->getTargetPoint();

        return $points;
    }

    /**
     * Converts an arc from its endpoint form to its center form.
     *
     * Follows SVG 1.1 appendix F.6.5, with the radius correction of F.6.6.2 for radii too
     * small to join the endpoints. Returns null when SVG draws the arc as a straight line:
     * a zero radius, or endpoints that coincide.
     *
     * @return array{float, float, float, float, float, float, float}|null center x and y, radii, x-axis rotation, start angle and sweep, angles in radians
     */
    private function getArcCenter(Point $start, ArcTo $arc): ?array
    {
        $end = $arc->getTargetPoint();
        $rx = abs($arc->getRx());
        $ry = abs($arc->getRy());

        if (0.0 === $rx || 0.0 === $ry || ($start->x === $end->x && $start->y === $end->y)) {
            return null;
        }

        $phi = deg2rad(fmod($arc->getXAxisRotation(), 360.0));
        $cosPhi = cos($phi);
        $sinPhi = sin($phi);

        // F.6.5.1: the midpoint offset, in the frame of the ellipse
        $halfDx = ($start->x - $end->x) / 2;
        $halfDy = ($start->y - $end->y) / 2;
        $x1 = $cosPhi * $halfDx + $sinPhi * $halfDy;
        $y1 = -$sinPhi * $halfDx + $cosPhi * $halfDy;

        // F.6.6.2: enlarge radii that cannot reach both endpoints
        $lambda = ($x1 * $x1) / ($rx * $rx) + ($y1 * $y1) / ($ry * $ry);
        if ($lambda > 1) {
            $rx *= sqrt($lambda);
            $ry *= sqrt($lambda);
        }

        // F.6.5.2: the center in the frame of the ellipse
        $numerator = $rx * $rx * $ry * $ry - $rx * $rx * $y1 * $y1 - $ry * $ry * $x1 * $x1;
        $denominator = $rx * $rx * $y1 * $y1 + $ry * $ry * $x1 * $x1;
        $coefficient = sqrt(max(0.0, $numerator) / $denominator);
        if ($arc->getLargeArcFlag() === $arc->getSweepFlag()) {
            $coefficient = -$coefficient;
        }
        $centerX1 = $coefficient * $rx * $y1 / $ry;
        $centerY1 = -$coefficient * $ry * $x1 / $rx;

        // F.6.5.3: the center in user space
        $cx = $cosPhi * $centerX1 - $sinPhi * $centerY1 + ($start->x + $end->x) / 2;
        $cy = $sinPhi * $centerX1 + $cosPhi * $centerY1 + ($start->y + $end->y) / 2;

        // F.6.5.5 and F.6.5.6: the start angle and the sweep the flags select
        $startX = ($x1 - $centerX1) / $rx;
        $startY = ($y1 - $centerY1) / $ry;
        $endX = (-$x1 - $centerX1) / $rx;
        $endY = (-$y1 - $centerY1) / $ry;

        $theta = atan2($startY, $startX);
        $delta = atan2($startX * $endY - $startY * $endX, $startX * $endX + $startY * $endY);

        if ($arc->getSweepFlag() && $delta < 0) {
            $delta += 2 * M_PI;
        } elseif (!$arc->getSweepFlag() && $delta > 0) {
            $delta -= 2 * M_PI;
        }

        return [$cx, $cy, $rx, $ry, $phi, $theta, $delta];
    }
}
