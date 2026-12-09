<?php

declare(strict_types=1);

namespace PyEmbroidery;

use Generator;

/**
 * Port of pyembroidery/Vp3Writer.py.
 */
final class Vp3Writer
{
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_JUMP;
    public const bool FULL_JUMP = false;
    // Since jump is stitch, full jump will result in pointless double stitch.
    // Vp3 can encode signed 16 bit deltas.
    public const int MAX_JUMP_DISTANCE = 3200;
    // coded beyond 255 tho, they count as jumps.
    public const int MAX_STITCH_DISTANCE = 255;

    /** @param resource $stream */
    public static function vp3WriteString8($stream, string $string): void
    {
        // Length prefix is a BYTE count (reader reads that many bytes);
        // character counting corrupts every following field for
        // non-ASCII text.
        WriteHelper::writeInt16be($stream, strlen($string));
        WriteHelper::writeStringUtf8($stream, $string);
    }

    /** @param resource $stream */
    public static function vp3WriteString16($stream, string $string): void
    {
        $encoded = mb_convert_encoding($string, 'UTF-16BE', 'UTF-8');
        if ($encoded === false) {
            $encoded = '';
        }
        WriteHelper::writeInt16be($stream, strlen($encoded));
        fwrite($stream, $encoded);
    }

    /**
     * @param resource $stream
     */
    public static function vp3WriteLengthAndBytes($stream, string $bytestring): void
    {
        WriteHelper::writeInt16be($stream, strlen($bytestring));
        fwrite($stream, $bytestring);
    }

    /** @param resource $stream */
    public static function vp3PatchByteOffset($stream, int $offset): void
    {
        $currentPos = ftell($stream);
        fseek($stream, $offset, SEEK_SET); // Absolute position seek.
        $position = $currentPos - $offset - 4; // 4 bytes int32
        WriteHelper::writeInt32be($stream, $position);
        fseek($stream, $currentPos, SEEK_SET); // Absolute position seek.
    }

    /**
     * @return Generator<int, array{0:list<EmbStitch>, 1:EmbThread}>
     */
    public static function getAsColorblocks(EmbPattern $pattern): Generator
    {
        $threadIndex = 0;
        $lastPos = 0;
        $end = count($pattern->stitches);
        foreach ($pattern->stitches as $pos => $stitch) {
            $command = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($command !== EmbConstant::COLOR_CHANGE) {
                continue;
            }
            $thread = $pattern->getThreadOrFiller($threadIndex);
            $threadIndex++;
            yield [array_slice($pattern->stitches, $lastPos, $pos - $lastPos), $thread];
            $lastPos = $pos;
        }
        $thread = $pattern->getThreadOrFiller($threadIndex);
        $threadIndex++;
        yield [array_slice($pattern->stitches, $lastPos, $end - $lastPos), $thread];
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $pattern->fixColorCount();

        WriteHelper::writeStringUtf8($f, "%vsm%");
        WriteHelper::writeInt8($f, 0);
        self::vp3WriteString16($f, "Produced by     Software Ltd");
        self::writeFile($pattern, $f);
    }

    /** @param resource $f */
    public static function writeFile(EmbPattern $pattern, $f): void
    {
        fwrite($f, "\x00\x02\x00");
        $placeholderDistanceEndOfFileBlock020 = ftell($f);
        WriteHelper::writeInt32be($f, 0); // placeholder
        // This refers to the end of the final block, not entire bytes.

        self::vp3WriteString16($f, "");
        // This is global notes and settings string.
        // "Setting:" followed by settings text.

        $countStitches = count($pattern->stitches);
        $colorblocks = iterator_to_array(self::getAsColorblocks($pattern));

        $countColorblocksTotal = count($colorblocks);

        $extends = $pattern->bounds();
        WriteHelper::writeInt32be($f, (int) ($extends[2] * 100)); // right
        WriteHelper::writeInt32be($f, (int) ($extends[1] * -100)); // -top
        WriteHelper::writeInt32be($f, (int) ($extends[0] * 100)); // left
        WriteHelper::writeInt32be($f, (int) ($extends[3] * -100)); // -bottom

        // EmbroiderModder Comment:
        // "this would be some(unknown) function of thread length"
        // Wilcom: 0C 54 == 3156
        // Note, this is the total stitch count, sans end command.
        $ends = $pattern->countStitchCommands(EmbConstant::END);
        $countJustStitches = $countStitches - $ends;

        WriteHelper::writeInt32be($f, $countJustStitches);
        WriteHelper::writeInt8($f, 0);
        WriteHelper::writeInt8($f, $countColorblocksTotal);
        WriteHelper::writeInt8($f, 12); // 0xC
        WriteHelper::writeInt8($f, 0);

        $countDesigns = 1;
        WriteHelper::writeInt8($f, $countDesigns); // Number of designs.
        for ($i = 0; $i < $countDesigns; $i++) {
            self::writeDesignBlock($f, $extends, $colorblocks);
        }
        self::vp3PatchByteOffset($f, $placeholderDistanceEndOfFileBlock020);
    }

    /**
     * @param resource $f
     * @param array{0:int|float,1:int|float,2:int|float,3:int|float} $extends
     * @param list<array{0:list<EmbStitch>,1:EmbThread}> $colorblocks
     */
    public static function writeDesignBlock($f, array $extends, array $colorblocks): void
    {
        fwrite($f, "\x00\x03\x00");
        $placeholderDistanceEndOfDesignBlock030 = ftell($f);
        WriteHelper::writeInt32be($f, 0);

        $countColorblocksTotal = count($colorblocks);

        $width = $extends[2] - $extends[0];
        $height = $extends[3] - $extends[1];
        $halfWidth = $width / 2;
        $halfHeight = $height / 2;
        $centerX = $extends[2] - $halfWidth;
        $centerY = $extends[3] - $halfHeight;

        WriteHelper::writeInt32be($f, (int) $centerX * 100); // initial x
        WriteHelper::writeInt32be($f, (int) $centerY * -100); // initial y
        WriteHelper::writeInt8($f, 0);
        WriteHelper::writeInt8($f, 0);
        WriteHelper::writeInt8($f, 0);

        // extends 2
        WriteHelper::writeInt32be($f, (int) $halfWidth * -100);
        WriteHelper::writeInt32be($f, (int) $halfWidth * 100);
        WriteHelper::writeInt32be($f, (int) $halfHeight * -100);
        WriteHelper::writeInt32be($f, (int) $halfHeight * 100);

        WriteHelper::writeInt32be($f, (int) $width * 100);
        WriteHelper::writeInt32be($f, (int) $height * 100);
        self::vp3WriteString16($f, ""); // This is notes and settings string.

        fwrite($f, "\x64\x64"); // write_int_16be(f, 25700)
        // maybe b'dd', maybe 100, 100
        WriteHelper::writeInt32be($f, 4096); // b'\x00\x00\x10\x00'
        WriteHelper::writeInt32be($f, 0); // b'\x00\x00\x00\x00'
        WriteHelper::writeInt32be($f, 0); // b'\x00\x00\x10\x00'
        WriteHelper::writeInt32be($f, 4096); // b'\x00\x00\x10\x00'

        fwrite($f, "xxPP\x01\x00");

        self::vp3WriteString16($f, "Produced by     Software Ltd");

        WriteHelper::writeInt16be($f, $countColorblocksTotal);

        $first = true;
        foreach ($colorblocks as $colorblock) {
            [$stitches, $thread] = $colorblock;
            self::writeVp3Colorblock($f, $first, $centerX, $centerY, $stitches, $thread);
            $first = false;
        }
        self::vp3PatchByteOffset($f, $placeholderDistanceEndOfDesignBlock030);
    }

    /**
     * @param resource $f
     * @param list<EmbStitch> $stitches
     */
    public static function writeVp3Colorblock($f, bool $first, float|int $centerX, float|int $centerY, array $stitches, EmbThread $thread): void
    {
        fwrite($f, "\x00\x05\x00");
        $placeholderDistanceEndOfColorBlock050 = ftell($f);
        WriteHelper::writeInt32be($f, 0);

        if (count($stitches) > 0) {
            $firstPosX = $stitches[0]->x;
            $firstPosY = $stitches[0]->y;
            if ($first) {
                $firstPosX = 0;
                $firstPosY = 0;
            }
            $lastPosX = $stitches[count($stitches) - 1]->x;
            $lastPosY = $stitches[count($stitches) - 1]->y;
        } else {
            $firstPosX = 0;
            $firstPosY = 0;
            $lastPosX = 0;
            $lastPosY = 0;
        }
        $startPositionFromCenterX = $firstPosX - $centerX;
        $startPositionFromCenterY = -($firstPosY - $centerY);
        WriteHelper::writeInt32be($f, (int) $startPositionFromCenterX * 100);
        WriteHelper::writeInt32be($f, (int) $startPositionFromCenterY * 100);

        self::vp3WriteThread($f, $thread);

        $blockShiftX = $lastPosX - $firstPosX;
        $blockShiftY = -($lastPosY - $firstPosY);

        WriteHelper::writeInt32be($f, (int) $blockShiftX * 100);
        WriteHelper::writeInt32be($f, (int) $blockShiftY * 100);

        self::writeStitchesBlock($f, $stitches, $firstPosX, $firstPosY);

        WriteHelper::writeInt8($f, 0);
        self::vp3PatchByteOffset($f, $placeholderDistanceEndOfColorBlock050);
    }

    /** @param resource $f */
    public static function vp3WriteThread($f, EmbThread $thread): void
    {
        fwrite($f, "\x01\x00"); // Single color, no transition.
        WriteHelper::writeInt24be($f, $thread->color);
        fwrite($f, "\x00\x00\x00\x05\x28"); // no parts, no length, Rayon 40-weight
        if ($thread->catalogNumber !== null) {
            self::vp3WriteString8($f, $thread->catalogNumber);
        } else {
            self::vp3WriteString8($f, "");
        }
        if ($thread->description !== null) {
            self::vp3WriteString8($f, $thread->description);
        } else {
            self::vp3WriteString8($f, $thread->hexColor());
        }
        if ($thread->brand !== null) {
            self::vp3WriteString8($f, $thread->brand);
        } else {
            self::vp3WriteString8($f, "");
        }
    }

    /**
     * @param resource $f
     * @param list<EmbStitch> $stitches
     */
    public static function writeStitchesBlock($f, array $stitches, float|int $firstPosX, float|int $firstPosY): void
    {
        // The 0, x, 0 bytes come before placeholders
        fwrite($f, "\x00\x01\x00");
        $placeholderDistanceToEndOfStitchesBlock010 = ftell($f);
        WriteHelper::writeInt32be($f, 0); // placeholder

        fwrite($f, "\x0A\xF6\x00");
        $lastX = $firstPosX;
        $lastY = $firstPosY;

        foreach ($stitches as $stitch) {
            $x = $stitch->x;
            $y = $stitch->y;
            $flags = $stitch->command & EmbConstant::COMMAND_MASK;
            $alt = $stitch->command & EmbConstant::FLAGS_MASK;
            if ($flags === EmbConstant::END) {
                // This is a trim command. The machine does not autotrim.
                // Consequently writers tend to add this explicit trim command.
                fwrite($f, "\x80\x03");
                break;
            } elseif ($flags === EmbConstant::COLOR_CHANGE) {
                // Colorchange commands divided the pattern into colorblocks.
                continue;
            } elseif ($flags === EmbConstant::TRIM) {
                fwrite($f, "\x80\x03");
                continue;
            } elseif ($flags === EmbConstant::SEQUIN_MODE) {
                continue;
            } elseif ($flags === EmbConstant::SEQUIN_EJECT) {
                continue;
            } elseif ($flags === EmbConstant::STOP) {
                continue;
            } elseif ($flags === EmbConstant::JUMP) {
                // VP3 has no jump commands. These are skipped.
                // It moves to the relevant location without needing to block the needlebar.
                continue;
            }
            $dx = (int) ($x - $lastX);
            $dy = (int) ($y - $lastY);
            $lastX += $dx;
            $lastY += $dy;
            if ($flags === EmbConstant::STITCH) {
                if ($dx >= -127 && $dx <= 127 && $dy >= -127 && $dy <= 127 && $alt === 0) {
                    WriteHelper::writeInt8($f, $dx);
                    WriteHelper::writeInt8($f, $dy);
                } else {
                    fwrite($f, "\x80\x01");
                    WriteHelper::writeInt16be($f, $dx);
                    WriteHelper::writeInt16be($f, $dy);
                    fwrite($f, "\x80\x02");
                }
            }
        }
        self::vp3PatchByteOffset($f, $placeholderDistanceToEndOfStitchesBlock010);
    }
}
