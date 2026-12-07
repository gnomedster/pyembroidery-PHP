<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/DsbReader.py.
 */
final class DsbReader
{
    /**
     * @param resource $f
     */
    public static function bStitchEncodingRead($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $ctrl = ord($bytes[0]);
            $y = -ord($bytes[1]);
            $x = ord($bytes[2]);

            if (($ctrl & 0x40) !== 0) {
                $y = -$y;
            }
            if (($ctrl & 0x20) !== 0) {
                $x = -$x;
            }

            if (($ctrl & 0b11111) === 0) {
                $out->stitch($x, $y);
                continue;
            }
            if (($ctrl & 0b11111) === 1) {
                $out->move($x, $y);
                continue;
            }
            if ($ctrl === 0xF8) {
                break;
            }
            if ($ctrl === 0xE7) {
                $out->trim();
                continue;
            }
            if ($ctrl === 0xE8) {
                $out->stop();
                continue;
            }
            if ($ctrl >= 0xE9 && $ctrl < 0xF8) {
                $needle = $ctrl - 0xE8;
                $out->needleChange($needle);
                continue;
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
        DstReader::dstReadHeader($f, $out);
        self::bStitchEncodingRead($f, $out);
    }
}
