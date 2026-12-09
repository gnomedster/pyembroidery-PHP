<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/InbReader.py.
 */
final class InbReader
{
    /**
     * @param resource $f
     */
    public static function readInbStitches($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $x = ord($bytes[0]);
            $y = -ord($bytes[1]);
            $ctrl = ord($bytes[2]);
            if (($ctrl & 0x20) !== 0) {
                $y = -$y;
            }
            if (($ctrl & 0x40) !== 0) {
                $x = -$x;
            }
            if (($ctrl & 0b1111) === 0x00) {
                $out->stitch($x, $y);
                continue;
            }
            if (($ctrl & 0b1111) === 0x01) {
                $out->colorChange($x, $y);
                continue;
            }
            if (($ctrl & 0b1111) === 0x02) {
                $out->move($x, $y);
                continue;
            }
            if ($ctrl === 0x04) {
                break;
            }
            break; // Uncaught Control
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
        fseek($f, $base + 0x2000, SEEK_SET);
        self::readInbStitches($f, $out);
    }
}
