<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/Vp3Reader.py.
 */
final class Vp3Reader
{
    /**
     * Reads the header strings which are 16be numbers of size followed by utf-16 text.
     *
     * @param resource $stream
     */
    public static function readVp3String16($stream): ?string
    {
        $stringLength = ReadHelper::readInt16be($stream) ?? 0;
        // VP3 header strings are UTF-16BE; decode explicitly instead of
        // assuming an LSB-first interpretation.
        $bytes = ReadHelper::readBytes($stream, $stringLength);
        if ($bytes === '') {
            return '';
        }
        $converted = @mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE');
        return $converted === false ? null : $converted;
    }

    /**
     * Reads the body strings which are 16be numbers followed by utf-8 text.
     *
     * @param resource $stream
     */
    public static function readVp3String8($stream): ?string
    {
        $stringLength = ReadHelper::readInt16be($stream) ?? 0;
        return ReadHelper::readString8($stream, $stringLength);
    }

    /** @param resource $stream */
    public static function skipVp3String($stream): void
    {
        $stringLength = ReadHelper::readInt16be($stream) ?? 0;
        fseek($stream, $stringLength, SEEK_CUR);
    }

    public static function signed32(int $b): int
    {
        $b &= 0xFFFFFFFF;
        if ($b > 0x7FFFFFFF) {
            return -0x100000000 + $b;
        }
        return $b;
    }

    public static function signed16(int $b0, int $b1): int
    {
        $b0 &= 0xFF;
        $b1 &= 0xFF;
        $b = ($b0 << 8) | $b1;
        if ($b > 0x7FFF) {
            return -0x10000 + $b;
        }
        return $b;
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $magic = ReadHelper::readBytes($f, 6);
        // magic code: %vsm%\0
        self::skipVp3String($f); // "Produced by     Software Ltd"
        fseek($f, 7, SEEK_CUR);
        self::skipVp3String($f); // "" comments and note string.
        fseek($f, 32, SEEK_CUR);
        $centerX = self::signed32(ReadHelper::readInt32be($f) ?? 0) / 100;
        $centerY = -(self::signed32(ReadHelper::readInt32be($f) ?? 0) / 100);
        fseek($f, 27, SEEK_CUR);
        self::skipVp3String($f); // ""
        fseek($f, 24, SEEK_CUR);
        self::skipVp3String($f); // "Produced by     Software Ltd"
        $countColors = ReadHelper::readInt16be($f) ?? 0;
        for ($i = 0; $i < $countColors; $i++) {
            self::vp3ReadColorblock($f, $out, $centerX, $centerY);
            if ($i + 1 < $countColors) { // Don't add the color change on the final read.
                $out->colorChange();
            }
        }
        $out->end();
    }

    /**
     * @param resource $f
     */
    public static function vp3ReadColorblock($f, EmbPattern $out, float|int $centerX, float|int $centerY): void
    {
        $bytescheck = ReadHelper::readBytes($f, 3); // \x00\x05\x00
        $distanceToNextBlock050 = ReadHelper::readInt32be($f) ?? 0;
        $blockEndPosition = $distanceToNextBlock050 + ftell($f);

        $startPositionX = self::signed32(ReadHelper::readInt32be($f) ?? 0) / 100;
        $startPositionY = -(self::signed32(ReadHelper::readInt32be($f) ?? 0) / 100);
        $absX = $startPositionX + $centerX;
        $absY = $startPositionY + $centerY;
        if ($absX != 0 && $absY != 0) {
            $out->moveAbs($absX, $absY);
        }
        $thread = self::vp3ReadThread($f);
        $out->addThread($thread);
        fseek($f, 15, SEEK_CUR);
        $bytescheck = ReadHelper::readBytes($f, 3); // \x0A\xF6\x00
        $stitchByteLength = $blockEndPosition - ftell($f);
        $stitchBytes = ReadHelper::readSigned($f, $stitchByteLength);
        $i = 0;
        $n = count($stitchBytes);
        while ($i < $n - 1) {
            $x = $stitchBytes[$i];
            $y = $stitchBytes[$i + 1];
            $i += 2;
            if (($x & 0xFF) !== 0x80) {
                $out->stitch($x, $y);
                continue;
            }
            if ($y === 0x01) {
                $x = self::signed16($stitchBytes[$i] ?? 0, $stitchBytes[$i + 1] ?? 0);
                $i += 2;
                $y = self::signed16($stitchBytes[$i] ?? 0, $stitchBytes[$i + 1] ?? 0);
                $i += 2;
                $out->stitch($x, $y);
                $i += 2;
                // Final element is typically 0x80 0x02, this is skipped regardless of its value.
            } elseif ($y === 0x02) {
                // This is only seen after 80 01 and should have been skipped. Has no known effect.
            } elseif ($y === 0x03) {
                $out->trim();
            }
        }
    }

    /**
     * @param resource $f
     */
    public static function vp3ReadThread($f): EmbThread
    {
        $thread = new EmbThread();
        $colors = ReadHelper::readInt8($f) ?? 0;
        $transition = ReadHelper::readInt8($f);
        for ($m = 0; $m < $colors; $m++) {
            $thread->color = ReadHelper::readInt24be($f) ?? 0;
            $parts = ReadHelper::readInt8($f);
            $colorLength = ReadHelper::readInt16be($f);
        }
        $threadType = ReadHelper::readInt8($f);
        $weight = ReadHelper::readInt8($f);
        $thread->catalogNumber = self::readVp3String8($f);
        $thread->description = self::readVp3String8($f);
        $thread->brand = self::readVp3String8($f);
        return $thread;
    }
}
