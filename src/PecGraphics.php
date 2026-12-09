<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PecGraphics.py (1-bit PEC graphic helpers).
 *
 * Graphics are lists of byte ints; functions that mutate take the
 * graphic by reference, mirroring Python list mutation.
 */
final class PecGraphics
{
    /** @return list<int> */
    public static function getBlank(): array
    {
        return PecGraphicsBlank::BYTES;
    }

    /**
     * @return list<int>
     */
    public static function create(int $width, int $height): array
    {
        // Bytes per row; ceil so partial bytes are not silently dropped
        // (upstream's float division raised TypeError in Python 3).
        $stride = intdiv($width + 7, 8);
        return array_fill(0, $stride * $height, 0x00);
    }

    /**
     * @param iterable<mixed> $points EmbStitch or [x, y] arrays
     * @param list<int> $graphic
     */
    public static function draw(iterable $points, array &$graphic, int $stride = 6): void
    {
        foreach ($points as $point) {
            try {
                if ($point instanceof EmbStitch) {
                    self::graphicMarkBit($graphic, (int) $point->x, (int) $point->y, $stride);
                } else {
                    self::graphicMarkBit($graphic, (int) $point[0], (int) $point[1], $stride);
                }
            } catch (\OutOfBoundsException) {
                // IndexError in Python: silently skip.
            }
        }
    }

    /**
     * @param array{0:int|float,1:int|float,2:int|float,3:int|float}|null $extends [left, top, right, bottom]
     * @param iterable<mixed> $points
     * @param list<int> $graphic
     */
    public static function drawScaled(?array $extends, iterable $points, array &$graphic, int $stride, int $buffer = 5): void
    {
        if ($extends === null) {
            self::draw($points, $graphic, $stride);
            return;
        }
        [$left, $top, $right, $bottom] = $extends;

        $diagramWidth = $right - $left;
        $diagramHeight = $bottom - $top;

        $graphicWidth = $stride * 8;
        $graphicHeight = count($graphic) / $stride;

        if ($diagramWidth == 0) {
            $diagramWidth = 1;
        }
        if ($diagramHeight == 0) {
            $diagramHeight = 1;
        }

        $scaleX = ($graphicWidth - $buffer) / (float) $diagramWidth;
        $scaleY = ($graphicHeight - $buffer) / (float) $diagramHeight;

        $scale = min($scaleX, $scaleY);

        $cx = ($right + $left) / 2;
        $cy = ($bottom + $top) / 2;

        $translateX = -$cx;
        $translateY = -$cy;

        $translateX *= $scale;
        $translateY *= $scale;

        $translateX += $graphicWidth / 2;
        $translateY += $graphicHeight / 2;

        foreach ($points as $point) {
            try {
                if ($point instanceof EmbStitch) {
                    self::graphicMarkBit(
                        $graphic,
                        (int) floor(($point->x * $scale) + $translateX),
                        (int) floor(($point->y * $scale) + $translateY),
                        $stride
                    );
                } else {
                    self::graphicMarkBit(
                        $graphic,
                        (int) floor(($point[0] * $scale) + $translateX),
                        (int) floor(($point[1] * $scale) + $translateY),
                        $stride
                    );
                }
            } catch (\OutOfBoundsException) {
                // skip
            }
        }
    }

    /**
     * Clears the graphic in place (every byte zeroed).
     *
     * Upstream's clear() is a no-op (`for b in graphic: b = 0` rebinds
     * a local in Python); we actually clear, by reference like
     * draw()/drawScaled().
     *
     * @param list<int> $graphic
     */
    public static function clear(array &$graphic): void
    {
        $n = count($graphic);
        for ($i = 0; $i < $n; $i++) {
            $graphic[$i] = 0;
        }
    }

    /**
     * Expressly sets the bit in the given graphic object.
     *
     * @param list<int> $graphic
     * @throws \OutOfBoundsException when the computed index is outside the graphic (Python IndexError)
     */
    public static function graphicMarkBit(array &$graphic, int $x, int $y, int $stride = 6): void
    {
        $index = ($y * $stride) + intdiv($x, 8);
        if ($index < 0 || $index >= count($graphic)) {
            throw new \OutOfBoundsException("graphic index out of range");
        }
        // Python x % 8 is floor-mod (always 0..7); PHP % can be negative.
        $bit = (($x % 8) + 8) % 8;
        $graphic[$index] |= 1 << $bit;
    }

    /**
     * Expressly unsets the bit in the given graphic object.
     *
     * @param list<int> $graphic
     */
    public static function graphicUnmarkBit(array &$graphic, int $x, int $y, int $stride = 6): void
    {
        $index = ($y * $stride) + intdiv($x, 8);
        if ($index < 0 || $index >= count($graphic)) {
            throw new \OutOfBoundsException("graphic index out of range");
        }
        $bit = (($x % 8) + 8) % 8;
        $graphic[$index] &= ~(1 << $bit);
    }

    /**
     * Prints graphic object in text.
     *
     * @param string|array $graphic byte string, list<int> of bytes, or [graphic, stride] tuple form
     */
    public static function getGraphicAsString(string|array $graphic, string $one = "#", string $zero = " "): string
    {
        $stride = 6;
        if (is_array($graphic) && isset($graphic[0]) && isset($graphic[1]) && (is_array($graphic[0]) || is_string($graphic[0])) && is_int($graphic[1])) {
            // tuple form (graphic, stride)
            $stride = $graphic[1];
            $graphic = $graphic[0];
        }
        if (is_string($graphic)) {
            $bytes = [];
            $len = strlen($graphic);
            for ($i = 0; $i < $len; $i++) {
                $bytes[] = ord($graphic[$i]);
            }
            $graphic = $bytes;
        }

        $chars = [];
        foreach ($graphic as $byte) {
            for ($i = 0; $i < 8; $i++) {
                $chars[] = (($byte >> $i) & 1) ? $one : $zero;
            }
        }
        $bitStride = 8 * $stride;
        $bitLength = 8 * count($graphic);
        $lines = [];
        for ($m = 0; $m < $bitLength; $m += $bitStride) {
            $lines[] = implode('', array_slice($chars, $m, $bitStride));
        }
        return implode("\n", $lines);
    }
}
