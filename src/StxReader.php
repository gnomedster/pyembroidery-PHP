<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/StxReader.py.
 */
final class StxReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        // File starts with STX
        fseek($f, 0x0C, SEEK_CUR);
        $colorStartPosition = ReadHelper::readInt32le($f);
        $dunnoBlockStartPosition = ReadHelper::readInt32le($f);
        $stitchStartPosition = ReadHelper::readInt32le($f) ?? 0;
        fseek($f, $stitchStartPosition, SEEK_SET);
        ExpReader::readExpStitches($f, $out);
    }
}
