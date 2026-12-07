<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/TapReader.py.
 */
final class TapReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        DstReader::dstReadStitches($f, $out, $settings);
    }
}
