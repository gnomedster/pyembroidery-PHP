<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/ZxyReader.py.
 */
final class ZxyReader
{
    /**
     * @param resource $f
     */
    public static function readZxyStitches($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $b0 = ord($bytes[0]);
            $b1 = ord($bytes[1]);
            $b2 = ord($bytes[2]);
            $ctrl = $b0;
            $x = $b1;
            $y = -$b2;
            if (($ctrl & 0x08) !== 0) {
                $x = -$x;
            }
            if (($ctrl & 0x04) !== 0) {
                $y = -$y;
            }
            $ctrl &= ~0x0C;
            if ($ctrl === 0) {
                $out->stitch($x, $y);
                continue;
            }
            if (($ctrl & 0x02) !== 0) {
                $out->move($x, $y);
                continue;
            }
            if (($ctrl & 0x20) !== 0) {
                if ($b1 === 0xFF) {
                    break;
                }
                $needle = $b2;
                $out->needleChange($needle);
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
        fseek($f, $base + 0x01, SEEK_SET);
        $stitchStartDistance = ReadHelper::readInt16be($f) ?? 0;
        fseek($f, $stitchStartDistance, SEEK_CUR);
        self::readZxyStitches($f, $out);
    }
}
