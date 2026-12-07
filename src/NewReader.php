<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/NewReader.py.
 */
final class NewReader
{
    /**
     * @param resource $f
     */
    public static function newStitchEncodingRead($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $x = ord($bytes[0]);
            $y = -ord($bytes[1]);
            $ctrl = ord($bytes[2]);

            if (($ctrl & 0b01000000) !== 0) {
                $x = -$x;
            }
            if (($ctrl & 0b00100000) !== 0) {
                $y = -$y;
            }
            $ctrl &= ~0b11100000;
            if ($ctrl === 0) {
                $out->stitch($x, $y);
                continue;
            }
            if ($ctrl === 0b00010001) {
                break;
            }
            if (($ctrl & 0b00000010) !== 0) {
                $out->colorChange();
                continue;
            }
            if (($ctrl & 0b00000001) !== 0) {
                $out->move($x, $y);
                continue;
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
        fseek($f, 2, SEEK_CUR); // stitchcount.
        self::newStitchEncodingRead($f, $out);
    }
}
