<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

/**
 * PL-7.3 (plan §1.5, Q17): the drawing of a comment, stored as SHAPES, never as a picture:
 *
 *   { "v": 1, "shapes": [ { "type": "pen"|"arrow"|"rect"|"ellipse", "color": "red"|"yellow"|"green"|"blue"|"white", "width": 1..3,
 *                           "points": [[x, y], ...] } ] }
 *
 * `x` and `y` are between 0 and 1 RELATIVE TO THE VIDEO PICTURE (not the player box), rounded here to 4 decimals. Limits: 1 to 20 shapes;
 * a pen 2 to 500 points, an arrow, a rectangle and an ellipse exactly 2 (start and end corner); at most 16 384 bytes once encoded. No key
 * other than these. Anything else is refused with `editing.drawing_invalid` (422) and a `reason` word in `meta`; nothing is repaired.
 */
final class EditingDrawing
{
    public const int VERSION = 1;

    public const int MAX_SHAPES = 20;

    public const int MAX_PEN_POINTS = 500;

    public const int MAX_BYTES = 16384;

    /** @var list<string> */
    public const array TYPES = ['pen', 'arrow', 'rect', 'ellipse'];

    /** @var list<string> */
    public const array COLORS = ['red', 'yellow', 'green', 'blue', 'white'];

    public const int MIN_WIDTH = 1;

    public const int MAX_WIDTH = 3;

    /**
     * The drawing as it is stored, or NULL for no drawing.
     *
     * @return array{v: int, shapes: list<array{type: string, color: string, width: int, points: list<array{0: float, 1: float}>}>}|null
     *
     * @throws EditingRefused
     */
    public static function normalise(mixed $in): ?array
    {
        if ($in === null) {
            return null;
        }
        if (! is_array($in) || array_is_list($in)) {
            throw self::refuse('not_an_object');
        }
        foreach (array_keys($in) as $key) {
            if (! in_array($key, ['v', 'shapes'], true)) {
                throw self::refuse('unknown_key');
            }
        }
        if (($in['v'] ?? null) !== self::VERSION) {
            throw self::refuse('version');
        }
        $shapes = $in['shapes'] ?? null;
        if (! is_array($shapes) || ! array_is_list($shapes) || $shapes === []) {
            throw self::refuse('shapes');
        }
        if (count($shapes) > self::MAX_SHAPES) {
            throw self::refuse('too_many_shapes');
        }
        $out = [];
        foreach ($shapes as $shape) {
            $out[] = self::shape($shape);
        }
        $drawing = ['v' => self::VERSION, 'shapes' => $out];
        if (strlen((string) json_encode($drawing)) > self::MAX_BYTES) {
            throw self::refuse('too_large');
        }

        return $drawing;
    }

    /** How many shapes a stored drawing holds (0 for none). @param  array<string, mixed>|null  $drawing */
    public static function shapeCount(?array $drawing): int
    {
        return $drawing === null ? 0 : count((array) ($drawing['shapes'] ?? []));
    }

    /**
     * @return array{type: string, color: string, width: int, points: list<array{0: float, 1: float}>}
     *
     * @throws EditingRefused
     */
    private static function shape(mixed $shape): array
    {
        if (! is_array($shape) || array_is_list($shape)) {
            throw self::refuse('not_an_object');
        }
        foreach (array_keys($shape) as $key) {
            if (! in_array($key, ['type', 'color', 'width', 'points'], true)) {
                throw self::refuse('unknown_key');
            }
        }
        $type = $shape['type'] ?? null;
        if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
            throw self::refuse('unknown_shape');
        }
        $color = $shape['color'] ?? null;
        if (! is_string($color) || ! in_array($color, self::COLORS, true)) {
            throw self::refuse('unknown_colour');
        }
        $width = $shape['width'] ?? null;
        if (! is_int($width) || $width < self::MIN_WIDTH || $width > self::MAX_WIDTH) {
            throw self::refuse('width');
        }
        $points = $shape['points'] ?? null;
        if (! is_array($points) || ! array_is_list($points)) {
            throw self::refuse('points');
        }
        $max = $type === 'pen' ? self::MAX_PEN_POINTS : 2;
        $min = 2;
        if (count($points) > $max) {
            throw self::refuse('too_many_points');
        }
        if (count($points) < $min) {
            throw self::refuse('points');
        }
        $clean = [];
        foreach ($points as $point) {
            if (! is_array($point) || ! array_is_list($point) || count($point) !== 2) {
                throw self::refuse('points');
            }
            $xy = [];
            foreach ($point as $c) {
                if ((! is_int($c) && ! is_float($c)) || ! is_finite((float) $c)) {
                    throw self::refuse('points');
                }
                if ($c < 0 || $c > 1) {
                    throw self::refuse('point_outside');
                }
                $xy[] = round((float) $c, 4);
            }
            $clean[] = [$xy[0], $xy[1]];
        }

        return ['type' => $type, 'color' => $color, 'width' => $width, 'points' => $clean];
    }

    private static function refuse(string $reason): EditingRefused
    {
        return new EditingRefused(EditingRefused::DRAWING_INVALID, 'The drawing could not be read. Draw it again.', 422, ['reason' => $reason]);
    }
}
