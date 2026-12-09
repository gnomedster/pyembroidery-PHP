<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/XxxWriter.py (Singer XXX).
 */
final class XxxWriter
{
    public const bool FULL_JUMP = false;
    public const bool ROUND = true;
    public const int MAX_JUMP_DISTANCE = 124; // 0xFCFF/2 16 bit signed, FD,FE,FF reserved.
    public const int MAX_STITCH_DISTANCE = 124;

    /** @param resource $f */
    public static function writeXxxHeaderB(EmbPattern $pattern, $f): void
    {
        $stitches = $pattern->stitches;
        for ($i = 0; $i < 0x17; $i++) {
            WriteHelper::writeInt8($f, 0x00);
        }
        WriteHelper::writeInt32le($f, count($stitches) - 1);
        // END command not called a command.
        for ($i = 0; $i < 0x0C; $i++) {
            WriteHelper::writeInt8($f, 0x00);
        }
        WriteHelper::writeInt32le($f, count($pattern->threadlist));
        WriteHelper::writeInt16le($f, 0x0000);

        $extends = $pattern->bounds();
        $width = (int) ($extends[2] - $extends[0]);
        $height = (int) ($extends[3] - $extends[1]);
        WriteHelper::writeInt16le($f, $width);
        WriteHelper::writeInt16le($f, $height);
        $last = $stitches[count($stitches) - 1] ?? new EmbStitch(0, 0, EmbConstant::END);
        WriteHelper::writeInt16le($f, (int) $last->x);
        WriteHelper::writeInt16le($f, (int) (-$last->y));
        WriteHelper::writeInt16le($f, (int) (-$extends[0]));
        WriteHelper::writeInt16le($f, (int) $extends[3]);
        for ($i = 0; $i < 0x42; $i++) {
            WriteHelper::writeInt8($f, 0x00);
        }
        WriteHelper::writeInt16le($f, 0x00); // unknown
        WriteHelper::writeInt16le($f, 0x00); // unknown
        for ($i = 0; $i < 0x73; $i++) {
            WriteHelper::writeInt8($f, 0x00);
        }
        WriteHelper::writeInt16le($f, 0x20);
        for ($i = 0; $i < 0x08; $i++) {
            WriteHelper::writeInt8($f, 0x00);
        }
    }

    /** @param resource $f */
    public static function writeXxxHeaderA(EmbPattern $pattern, $f): void
    {
        $stitches = $pattern->stitches;
        for ($i = 0; $i < 0x17; $i++) {
            WriteHelper::writeInt8($f, 0x00);
        }
        WriteHelper::writeInt32le($f, count($stitches) - 1);
        // END command not called a command.
        for ($i = 0; $i < 0x0C; $i++) {
            WriteHelper::writeInt8($f, 0x00);
        }
        WriteHelper::writeInt32le($f, count($pattern->threadlist));
        WriteHelper::writeInt16le($f, 0x0000);

        $last = $stitches[count($stitches) - 1] ?? new EmbStitch(0, 0, EmbConstant::END);
        WriteHelper::writeInt16le($f, (int) $last->x); // correct
        WriteHelper::writeInt16le($f, (int) (-$last->y)); // correct
        for ($i = 0; $i < 0x85; $i++) {
            WriteHelper::writeInt8($f, 0x00);
        }
        fwrite($f, "XXX");
        for ($i = 0; $i < 0x39; $i++) {
            WriteHelper::writeInt8($f, 0x00);
        }
        WriteHelper::writeInt16le($f, 0x20);
        for ($i = 0; $i < 0x08; $i++) {
            WriteHelper::writeInt8($f, 0x00);
        }
    }

    /** @param resource $f */
    public static function writeXxxStitches(EmbPattern $pattern, $f): void
    {
        $xx = 0;
        $yy = 0;
        foreach ($pattern->stitches as $stitch) {
            $x = $stitch->x;
            $y = $stitch->y;
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            $dx = (int) round($x - $xx, 0, PHP_ROUND_HALF_EVEN);
            $dy = (int) round($y - $yy, 0, PHP_ROUND_HALF_EVEN);
            $xx += $dx;
            $yy += $dy;
            if ($data === EmbConstant::COLOR_CHANGE || $data === EmbConstant::STOP) {
                WriteHelper::writeInt8($f, 0x7F);
                WriteHelper::writeInt8($f, 0x08);
                WriteHelper::writeInt8($f, $dx);
                WriteHelper::writeInt8($f, -$dy);
                continue;
            }
            if ($data === EmbConstant::END) {
                break;
            }
            if ($data === EmbConstant::STITCH) {
                if ($dx > -124 && $dx < 124 && $dy > -124 && $dy < 124) {
                    WriteHelper::writeInt8($f, $dx);
                    WriteHelper::writeInt8($f, -$dy);
                    continue;
                } else {
                    WriteHelper::writeInt8($f, 0x7D);
                    WriteHelper::writeInt16le($f, $dx);
                    WriteHelper::writeInt16le($f, -$dy);
                    continue;
                }
            }
            if ($data === EmbConstant::TRIM) {
                WriteHelper::writeInt8($f, 0x7F);
                WriteHelper::writeInt8($f, 0x03);
                WriteHelper::writeInt8($f, $dx);
                WriteHelper::writeInt8($f, -$dy);
                continue;
            }
            if ($data === EmbConstant::JUMP) {
                WriteHelper::writeInt8($f, 0x7F);
                WriteHelper::writeInt8($f, 0x01);
                WriteHelper::writeInt8($f, $dx);
                WriteHelper::writeInt8($f, -$dy);
                continue;
            }
        }
    }

    /** @param resource $f */
    public static function writeXxxColors(EmbPattern $pattern, $f): void
    {
        WriteHelper::writeInt8($f, 0x00);
        WriteHelper::writeInt8($f, 0x00);
        $currentColor = 0;
        foreach ($pattern->threadlist as $color) {
            WriteHelper::writeInt8($f, 0x00);
            WriteHelper::writeInt8($f, $color->getRed());
            WriteHelper::writeInt8($f, $color->getGreen());
            WriteHelper::writeInt8($f, $color->getBlue());
            $currentColor++;
        }
        for ($i = 0; $i < 21 - $currentColor; $i++) {
            WriteHelper::writeInt32le($f, 0x00000000);
        }
        WriteHelper::writeInt32le($f, 0xFFFFFF00);
        WriteHelper::writeInt8($f, 0x00);
        WriteHelper::writeInt8($f, 0x01);
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        self::writeXxxHeaderB($pattern, $f);
        $placeHolderForEndOfStitches = ftell($f);
        WriteHelper::writeInt32le($f, 0x00000000);
        self::writeXxxStitches($pattern, $f);
        $endOfStitches = ftell($f);
        fseek($f, $placeHolderForEndOfStitches, SEEK_SET);
        WriteHelper::writeInt32le($f, $endOfStitches);
        fseek($f, $endOfStitches, SEEK_SET);
        WriteHelper::writeInt8($f, 0x7F);
        WriteHelper::writeInt8($f, 0x7F);
        WriteHelper::writeInt8($f, 0x02);
        WriteHelper::writeInt8($f, 0x14);
        self::writeXxxColors($pattern, $f);
    }
}
