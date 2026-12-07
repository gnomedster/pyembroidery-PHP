<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/SpxReader.py.
 */
final class SpxReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        fseek($f, 0x11E, SEEK_CUR);
        while (true) {
            $bytes = ReadHelper::readBytes($f, 2);
            if (strlen($bytes) !== 2) {
                break;
            }
            $dy = -ReadHelper::signed16(ReadHelper::readInt16be($f) ?? 0);
            $dx = ReadHelper::signed16(ReadHelper::readInt16be($f) ?? 0);
            $c = ReadHelper::signed8(ReadHelper::readInt8($f) ?? 0);
            $dy -= $c;
            $bytes2 = ReadHelper::readBytes($f, 2);
            if (strlen($bytes2) !== 2) {
                break;
            }
            $out->stitch($dx, $dy);
        }
    }
}
