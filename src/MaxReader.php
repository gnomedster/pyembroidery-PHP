<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/MaxReader.py.
 */
final class MaxReader
{
    public const float MAX_SIZE_CONVERSION_RATIO = 1.235;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        fseek($f, $base + 0xD5, SEEK_SET);
        $stitchCount = ReadHelper::readInt32le($f) ?? 0;
        for ($i = 0; $i < $stitchCount; $i++) {
            $x = ReadHelper::readInt24le($f) ?? 0;
            $c0 = ReadHelper::readInt8($f);
            $y = ReadHelper::readInt24le($f) ?? 0;
            $c1 = ReadHelper::readInt8($f);
            $x = ReadHelper::signed24($x);
            $y = ReadHelper::signed24($y);
            $x *= self::MAX_SIZE_CONVERSION_RATIO;
            $y *= self::MAX_SIZE_CONVERSION_RATIO;
            if ($c1 === null) {
                break;
            }
            $out->stitchAbs($x, $y);
        }
        $out->end();
    }
}
