<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/StcReader.py.
 */
final class StcReader
{
    /**
     * @param resource $f
     */
    public static function stcStitchEncodingRead($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $x = ReadHelper::signed8(ord($bytes[0]));
            $y = -ReadHelper::signed8(ord($bytes[1]));
            $ctrl = ord($bytes[2]);

            if ($ctrl === 0x01) {
                $out->stitch($x, $y);
                continue;
            }
            if ($ctrl === 0x00) {
                $out->move($x, $y);
                continue;
            }
            if ($ctrl === 25) {
                break;
            } else {
                $needle = $ctrl - 2;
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
        fseek($f, 0x28, SEEK_CUR); // DESIGN: xxxxxx STITCHES: xxxx.
        self::stcStitchEncodingRead($f, $out);
    }
}
