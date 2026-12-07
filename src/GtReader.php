<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/GtReader.py.
 */
final class GtReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        fseek($f, 0x200);
        DszReader::zStitchEncodingRead($f, $out);
    }
}
