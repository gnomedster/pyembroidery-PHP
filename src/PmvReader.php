<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PmvReader.py.
 */
final class PmvReader
{
    /**
     * @param list<EmbStitch> $stitches
     * @return array{0:float|int,1:float|int,2:float|int,3:float|int}
     */
    public static function findExtends(array $stitches): array
    {
        $minX = INF;
        $minY = INF;
        $maxX = -INF;
        $maxY = -INF;
        foreach ($stitches as $stitch) {
            if ($stitch->x > $maxX) {
                $maxX = $stitch->x;
            }
            if ($stitch->x < $minX) {
                $minX = $stitch->x;
            }
            if ($stitch->y > $maxY) {
                $maxY = $stitch->y;
            }
            if ($stitch->y < $minY) {
                $minY = $stitch->y;
            }
        }
        return [$minX, $minY, $maxX, $maxY];
    }

    /**
     * PMV files are stitch files, not embroidery.
     *
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function readPmvStitches($f, EmbPattern $out, ?array $settings = null): void
    {
        $px = 0;
        while (true) {
            $stitchCount = ReadHelper::readInt16le($f);
            $blockLength = ReadHelper::readInt16le($f);
            if ($blockLength === null) {
                return;
            }
            if ($blockLength >= 256) {
                break;
            }
            if ($stitchCount === 0) {
                continue;
            }
            for ($i = 0; $i < $stitchCount; $i++) {
                $x = ReadHelper::readInt8($f) ?? 0;
                $y = ReadHelper::readInt8($f) ?? 0;
                if ($y > 16) {
                    $y = -(32 - $y); // This is 5 bit signed number.
                }
                if ($x > 32) {
                    $x = -(64 - $x); // This is a 6 bit signed number.
                }
                $x *= 2.5;
                $y *= -2.5;
                $dx = $x;
                $out->stitchAbs($px + $x, $y); // This is a hybrid relative, absolute value.
                $px += $dx;
            }
        }
        $out->end();
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        fseek($f, $base + 0x64, SEEK_SET);
        self::readPmvStitches($f, $out);
    }
}
