<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/MitReader.py.
 */
final class MitReader
{
    public const float MIT_SIZE_CONVERSION_RATIO = 2.0 / 1.0;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $previousCtrl = -1;
        while (true) {
            $bytes = ReadHelper::readBytes($f, 2);
            if (strlen($bytes) !== 2) {
                break;
            }
            $b0 = ord($bytes[0]);
            $b1 = ord($bytes[1]);
            $x = $b0 & 0x1F;
            $y = -($b1 & 0x1F);
            $x *= self::MIT_SIZE_CONVERSION_RATIO;
            $y *= self::MIT_SIZE_CONVERSION_RATIO;
            if (($b0 & 0b10000000) !== 0) {
                $x = -$x;
            }
            if (($b1 & 0b10000000) !== 0) {
                $y = -$y;
            }
            $ctrl = (($b0 & 0x60) >> 3) | (($b1 & 0x60) >> 5);
            if ($ctrl === 0b0111) {
                $out->stitch($x, $y);
                $previousCtrl = $ctrl;
                continue;
            } elseif ($ctrl === 0b1100) {
                $out->move($x, $y);
            } elseif ($ctrl === 0b0100) {
                $out->stitch($x, $y);
            } elseif ($ctrl === 0b0101) {
                $out->stitch($x, $y);
            } elseif ($ctrl === 0b1000) {
                if ($previousCtrl === 0b111) {
                    $out->colorChange();
                }
            } elseif ($ctrl === 0b0000) {
                $out->end(); // 0 appears at end.
            } else {
                $out->stitch($x, $y);
            }
            $previousCtrl = $ctrl;
        }
        $out->end();
    }
}
