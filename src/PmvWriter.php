<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PmvWriter.py (Brother PMV stitch format).
 */
final class PmvWriter
{
    public const int MAX_STITCH_DISTANCE = 70;
    public const int MAX_PERMITTED_STITCHES = 100;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $maxX = -200000000;
        $minX = 200000000;
        $maxY = -200000000;
        $minY = 200000000;
        $pointCount = 0;
        foreach ($pattern->stitches as $stitch) {
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            $x = $stitch->x;
            $y = -$stitch->y;
            if ($data === EmbConstant::STITCH || $data === EmbConstant::JUMP) {
                $pointCount++;
                if ($x > $maxX) {
                    $maxX = $x;
                }
                if ($x < $minX) {
                    $minX = $x;
                }
                if ($y > $maxY) {
                    $maxY = $y;
                }
                if ($y < $minY) {
                    $minY = $y;
                }
            }
            if ($pointCount >= self::MAX_PERMITTED_STITCHES) {
                break;
            }
        }
        $centerY = ($minY + $maxY) / 2.0;
        $normalMaxY = $maxY - $centerY;
        if ($normalMaxY > 35.0) { // 14 * 2.5 = 35.0
            $scaleY = 14.0 / $normalMaxY; // 1 / (normal_max_y / 14.0)
        } else {
            $scaleY = 1.0 / 2.5; // pure unit conversion.
        }
        $scaleX = 1.0 / 2.5;

        WriteHelper::writeStringUtf8($f, "#PMV0001");
        $header = "....................................";
        WriteHelper::writeStringUtf8($f, substr($header, 0, 36));
        fwrite($f,
            "\x01\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x01" .
            "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00" .
            "\x00\x00\x00\x00\x00\x00\x00\x01\x00\x00\x00\x00\x00\x00" .
            "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x01\x00\x00"
        );

        WriteHelper::writeInt16le($f, $pointCount);
        WriteHelper::writeInt16le($f, $pointCount * 2);
        $pointIndex = -1;
        $maxX = -200000000;
        $minX = 200000000;
        $maxY = -200000000;
        $minY = 200000000;
        $xx = 0;
        foreach ($pattern->stitches as $stitch) {
            $pointIndex++;
            if ($pointIndex >= $pointCount) {
                break;
            }
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            $x = $stitch->x;
            $y = -$stitch->y;
            $x *= $scaleX;
            $y -= $centerY;
            $y *= $scaleY;
            $y = (int) round($y, 0, PHP_ROUND_HALF_EVEN);
            $x = (int) round($x - $xx, 0, PHP_ROUND_HALF_EVEN);
            $xx += $x;
            if ($data === EmbConstant::STITCH || $data === EmbConstant::JUMP) {
                if ($xx > $maxX) {
                    $maxX = $xx;
                }
                if ($xx < $minX) {
                    $minX = $xx;
                }
                if ($y > $maxY) {
                    $maxY = $y;
                }
                if ($y < $minY) {
                    $minY = $y;
                }

                if ($x < 0) {
                    $x += 64;
                }
                if ($y < 0) {
                    $y += 32;
                }
                WriteHelper::writeInt8($f, $x);
                WriteHelper::writeInt8($f, $y);
                continue;
            }
        }
        WriteHelper::writeInt16le($f, 0);
        WriteHelper::writeInt16le($f, 256);
        fwrite($f, "\x00\x00\x00\x00\x05\x00\x00\x00" . "\x00\x00\x00\x00\x00\x00\x02\x00");
        WriteHelper::writeInt16le($f, 256);
        WriteHelper::writeInt8($f, 0);
        WriteHelper::writeInt8($f, 0);
        $lengthRange = $maxX - $minX;
        self::writeLengthLookupTable($f, $lengthRange);
        $widthRange = $maxY - $minY;
        self::writeWidthLookupTable($f, $widthRange);
        WriteHelper::writeInt16le($f, 0x12);
        fwrite($f, "\x00\x00\x00\x00\x00\x00\x00\x00" . "\x00\x00\x00\x00\x00\x00\x00\x00");
    }

    /** @param resource $f */
    public static function writeLengthLookupTable($f, int $lengthRange): void
    {
        // I've not solved this for how they are actually made, writing a something that should work.
        $writeValues = [
            [0, 0],
            [10, 71],
            [20, 143],
            [40, 214],
            [60, 286],
            [80, 357],
            [100, 429],
            [120, 500],
            [140, 571],
            [160, 714],
            [180, 786],
            [200, 857],
            [250, 1000],
            [300, 1286],
            [350, 1429],
            [400, 1571],
            [450, 1786],
            [500, 2000],
        ];

        $steps = count($writeValues);
        WriteHelper::writeInt8($f, $steps - 1); // (500, 2000)
        WriteHelper::writeInt8($f, $steps);
        foreach ($writeValues as $value) {
            [$lengthAtStep, $otherAtStep] = $value;
            WriteHelper::writeInt16le($f, $lengthAtStep);
            WriteHelper::writeInt16le($f, $otherAtStep);
        }
    }

    /** @param resource $f */
    public static function writeWidthLookupTable($f, int $widthRange): void
    {
        if ($widthRange === 0) {
            WriteHelper::writeInt8($f, 0);
            WriteHelper::writeInt8($f, 1);
            WriteHelper::writeInt16le($f, 8192);
            WriteHelper::writeInt16le($f, 1000);
            return;
        }
        $steps = 15;
        $secondMax = 28000.0 / (float) $widthRange;
        $secondStep = $secondMax / (float) ($steps - 1);
        WriteHelper::writeInt8($f, $steps - 1);
        WriteHelper::writeInt8($f, $steps);
        for ($i = 0; $i < $steps; $i++) {
            $widthAtStep = 50 * $i;
            $otherAtStep = $secondStep * $i;

            WriteHelper::writeInt16le($f, $widthAtStep);
            WriteHelper::writeInt16le($f, (int) round($otherAtStep, 0, PHP_ROUND_HALF_EVEN));
        }
    }
}
