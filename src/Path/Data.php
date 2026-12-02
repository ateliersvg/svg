<?php

declare(strict_types=1);

namespace Atelier\Svg\Path;

use Atelier\Svg\Geometry\Point;
use Atelier\Svg\Path\Segment\ArcTo;
use Atelier\Svg\Path\Segment\ClosePath;
use Atelier\Svg\Path\Segment\CurveTo;
use Atelier\Svg\Path\Segment\HorizontalLineTo;
use Atelier\Svg\Path\Segment\LineTo;
use Atelier\Svg\Path\Segment\MoveTo;
use Atelier\Svg\Path\Segment\QuadraticCurveTo;
use Atelier\Svg\Path\Segment\SegmentInterface;
use Atelier\Svg\Path\Segment\SmoothCurveTo;
use Atelier\Svg\Path\Segment\SmoothQuadraticCurveTo;
use Atelier\Svg\Path\Segment\VerticalLineTo;

final class Data implements \Stringable
{
    /**
     * @param SegmentInterface[] $segments
     */
    public function __construct(private array $segments = [])
    {
    }

    /**
     * @return SegmentInterface[]
     */
    public function getSegments(): array
    {
        return $this->segments;
    }

    public function addSegment(SegmentInterface $segment): void
    {
        $this->segments[] = $segment;
    }

    /**
     * Reverses the path direction.
     *
     * Each subpath is reversed in place and keeps its segments: a line stays a line, H and
     * V keep their command, a curve swaps its control points, and an arc flips its sweep
     * flag. A closed subpath still starts on its first point and stays closed. Smooth
     * curves are written in explicit form, since the control point they reflect moves.
     * The result uses absolute coordinates. A path that draws nothing comes back as it is.
     */
    public function reverse(): self
    {
        $reversed = [];

        foreach ($this->getAbsoluteSubpaths() as [$start, $segments, $closed]) {
            $end = [] === $segments ? $start : $segments[array_key_last($segments)]['to'];

            if ($closed) {
                // Start where the subpath started: the closing line, run backwards, comes first
                $reversed[] = new MoveTo('M', $start);
                if (!$end->equals($start, 0.0)) {
                    $reversed[] = new LineTo('L', $end);
                }
            } else {
                $reversed[] = new MoveTo('M', $end);
            }

            $backwards = array_reverse($segments);

            // A straight line back to the start is the closing segment Z already draws
            $first = $segments[0]['segment'] ?? null;
            if ($closed && ($first instanceof LineTo || $first instanceof HorizontalLineTo || $first instanceof VerticalLineTo)) {
                array_pop($backwards);
            }

            foreach ($backwards as $segment) {
                $reversed[] = $this->reverseSegment($segment['segment'], $segment['from']);
            }

            if ($closed) {
                $reversed[] = new ClosePath('Z');
            }
        }

        // Nothing drawn, nothing to reverse
        if ([] === $reversed) {
            return new self($this->segments);
        }

        return new self($reversed);
    }

    /**
     * Splits the path into subpaths of absolute segments, with S and T written as C and Q.
     *
     * @return list<array{Point, list<array{segment: SegmentInterface, from: Point, to: Point}>, bool}>
     */
    private function getAbsoluteSubpaths(): array
    {
        $subpaths = [];
        $start = null;
        $segments = [];
        $currentPoint = new Point(0, 0);
        $previousCubic = null;
        $previousQuadratic = null;

        foreach (PathUtils::toAbsolute($this)->getSegments() as $segment) {
            if ($segment instanceof MoveTo || $segment instanceof ClosePath) {
                if (null !== $start) {
                    $subpaths[] = [$start, $segments, $segment instanceof ClosePath];
                }

                $currentPoint = $segment instanceof MoveTo ? $segment->getTargetPoint() : ($start ?? $currentPoint);
                $start = $segment instanceof MoveTo ? $currentPoint : null;
                $segments = [];
                $previousCubic = null;
                $previousQuadratic = null;

                continue;
            }

            // A drawing command after a closepath opens a subpath on the point the pen rests on
            $start ??= $currentPoint;
            $cubic = null;
            $quadratic = null;

            if ($segment instanceof SmoothCurveTo) {
                $control = null === $previousCubic ? $currentPoint : $this->reflectPoint($previousCubic, $currentPoint);
                $segment = new CurveTo('C', $control, $segment->getControlPoint2(), $segment->getTargetPoint());
            } elseif ($segment instanceof SmoothQuadraticCurveTo) {
                $control = null === $previousQuadratic ? $currentPoint : $this->reflectPoint($previousQuadratic, $currentPoint);
                $segment = new QuadraticCurveTo('Q', $control, $segment->getTargetPoint());
            }

            if ($segment instanceof CurveTo) {
                $cubic = $segment->getControlPoint2();
            } elseif ($segment instanceof QuadraticCurveTo) {
                $quadratic = $segment->getControlPoint();
            }

            if ($segment instanceof HorizontalLineTo) {
                $to = new Point($segment->getX(), $currentPoint->y);
            } elseif ($segment instanceof VerticalLineTo) {
                $to = new Point($currentPoint->x, $segment->getY());
            } else {
                $to = $segment->getTargetPoint() ?? $currentPoint;
            }

            $segments[] = ['segment' => $segment, 'from' => $currentPoint, 'to' => $to];
            $currentPoint = $to;
            $previousCubic = $cubic;
            $previousQuadratic = $quadratic;
        }

        if (null !== $start) {
            $subpaths[] = [$start, $segments, false];
        }

        return $subpaths;
    }

    /**
     * Rewrites an absolute segment so it runs from its end back to its start.
     */
    private function reverseSegment(SegmentInterface $segment, Point $from): SegmentInterface
    {
        return match (true) {
            $segment instanceof HorizontalLineTo => new HorizontalLineTo('H', $from->x),
            $segment instanceof VerticalLineTo => new VerticalLineTo('V', $from->y),
            $segment instanceof CurveTo => new CurveTo('C', $segment->getControlPoint2(), $segment->getControlPoint1(), $from),
            $segment instanceof QuadraticCurveTo => new QuadraticCurveTo('Q', $segment->getControlPoint(), $from),
            $segment instanceof ArcTo => new ArcTo(
                'A',
                $segment->getRx(),
                $segment->getRy(),
                $segment->getXAxisRotation(),
                $segment->getLargeArcFlag(),
                !$segment->getSweepFlag(),
                $from,
            ),
            default => new LineTo('L', $from),
        };
    }

    private function reflectPoint(Point $point, Point $center): Point
    {
        return new Point(2 * $center->x - $point->x, 2 * $center->y - $point->y);
    }

    /**
     * Gets a subpath from start to end segment index.
     */
    public function subpath(int $start, int $end): self
    {
        $subSegments = array_slice($this->segments, $start, $end - $start + 1);

        return new self($subSegments);
    }

    /**
     * Counts the number of segments in this path.
     */
    public function count(): int
    {
        return count($this->segments);
    }

    /**
     * Checks if the path is empty.
     */
    public function isEmpty(): bool
    {
        return empty($this->segments);
    }

    /**
     * Serializes the path data to a string.
     */
    public function toString(): string
    {
        $pathData = '';
        foreach ($this->segments as $segment) {
            $args = $segment->commandArgumentsToString();
            $pathData .= $segment->getCommand().$args;
        }

        return trim($pathData);
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
