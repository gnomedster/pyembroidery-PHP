<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PhcReader.py.
 */
final class PhcReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        fseek($f, $base + 0x4A, SEEK_SET);
        $pecGraphicIconHeight = ReadHelper::readInt8($f) ?? 0;
        fseek($f, 1, SEEK_CUR);
        $pecGraphicByteStride = ReadHelper::readInt8($f) ?? 0;
        $colorCount = ReadHelper::readInt16le($f) ?? 0;
        $threadset = EmbThreadPec::getThreadSet();
        for ($i = 0; $i < $colorCount; $i++) {
            $colorIndex = ReadHelper::readInt8($f);
            if ($colorIndex === null) {
                return; // File terminated before expected end.
            }
            $out->addThread($threadset[$colorIndex % count($threadset)]);
        }
        $byteSize = $pecGraphicByteStride * $pecGraphicIconHeight;
        PecReader::readPecGraphics(
            $f,
            $out,
            $byteSize,
            $pecGraphicByteStride,
            $colorCount,
            $out->threadlist
        );
        fseek($f, $base + 0x2B, SEEK_SET);
        $pecAdd = ReadHelper::readInt8($f) ?? 0; // Size of pre-graphics, post copyright header.
        fseek($f, 4, SEEK_CUR); // 0x30, graphics end size.
        $pecOffset = ReadHelper::readInt16le($f) ?? 0;
        fseek($f, $base + $pecOffset + $pecAdd, SEEK_SET);
        $bytesInSection = ReadHelper::readInt16le($f) ?? 0; // Primary bounds.
        fseek($f, $bytesInSection, SEEK_CUR);
        $bytesInSection2 = ReadHelper::readInt32le($f) ?? 0; // Sectional bounds.
        fseek($f, $bytesInSection2 + 10, SEEK_CUR);
        $colorCount2 = ReadHelper::readInt8($f) ?? 0;
        fseek($f, $colorCount2 + 0x1D, SEEK_CUR); // 1D toto back
        PecReader::readPecStitches($f, $out);
        $out->interpolateDuplicateColorAsStop();
    }
}
