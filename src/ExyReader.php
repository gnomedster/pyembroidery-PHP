<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/ExyReader.py.
 */
final class ExyReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        fseek($f, 0x100);
        DstReader::dstReadStitches($f, $out, $settings);
    }
}
