<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PhbReader.py.
 */
final class PhbReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        // should start #PHB0003
        fseek($f, $base + 0x71, SEEK_SET);
        $colorCount = ReadHelper::readInt16le($f) ?? 0;
        $threadset = EmbThreadPec::getThreadSet();
        for ($i = 0; $i < $colorCount; $i++) {
            $idx = (ReadHelper::readInt8($f) ?? 0) % count($threadset);
            $out->addThread($threadset[$idx]);
        }

        $fileOffset = $base + 0x52;

        fseek($f, $base + 0x54, SEEK_SET);
        $fileOffset += ReadHelper::readInt32le($f) ?? 0;

        fseek($f, $fileOffset, SEEK_SET);
        $fileOffset += (ReadHelper::readInt32le($f) ?? 0) + 2;

        fseek($f, $fileOffset, SEEK_SET);
        $fileOffset += ReadHelper::readInt32le($f) ?? 0;

        fseek($f, $fileOffset + 14, SEEK_SET);

        $colorCount2 = ReadHelper::readInt8($f) ?? 0;
        // 10 bytes unknown, PEC extends.
        fseek($f, $colorCount2 + 0x15, SEEK_CUR);

        PecReader::readPecStitches($f, $out);
        $out->interpolateDuplicateColorAsStop();
    }
}
