<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/TbfWriter.py (Tajima TBF).
 */
final class TbfWriter
{
    public const bool FULL_JUMP = false;
    public const bool ROUND = true;
    public const int MAX_JUMP_DISTANCE = 127;
    public const int MAX_STITCH_DISTANCE = 127;
    public const int THREAD_CHANGE_COMMAND = EmbConstant::NEEDLE_SET;
    public const bool EXPLICIT_TRIM = true;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        if ($settings !== null && array_key_exists("ct0", $settings)) {
            $ct0 = $settings["ct0"];
            self::writeCt0($pattern, (string) $ct0);
        }
        $bounds = $pattern->bounds();

        $name = $pattern->getMetadata("name", "Untitled");
        WriteHelper::writeStringUtf8($f, "3.00");
        for ($i = ftell($f); $i < 0x80; $i++) {
            fwrite($f, "\x20"); // space
        }
        WriteHelper::writeStringUtf8($f, sprintf("LA:%-16s\r", PyStr::format($name)));
        WriteHelper::writeStringUtf8($f, sprintf("ST:%7d\r", $pattern->countStitches()));
        WriteHelper::writeStringUtf8($f, sprintf("CO:%3d\r", $pattern->countNeedleSets()));

        WriteHelper::writeStringUtf8($f, sprintf("+X:%5d\r", abs($bounds[2])));
        WriteHelper::writeStringUtf8($f, sprintf("-X:%5d\r", abs($bounds[0])));
        WriteHelper::writeStringUtf8($f, sprintf("+Y:%5d\r", abs($bounds[3])));
        WriteHelper::writeStringUtf8($f, sprintf("-Y:%5d\r", abs($bounds[1])));
        $ax = 0;
        $ay = 0;
        if (count($pattern->stitches) > 0) {
            $last = count($pattern->stitches) - 1;
            $ax = (int) $pattern->stitches[$last]->x;
            $ay = -(int) $pattern->stitches[$last]->y;
        }
        if ($ax >= 0) {
            WriteHelper::writeStringUtf8($f, sprintf("AX:+%5d\r", $ax));
        } else {
            WriteHelper::writeStringUtf8($f, sprintf("AX:-%5d\r", abs($ax)));
        }
        if ($ay >= 0) {
            WriteHelper::writeStringUtf8($f, sprintf("AY:+%5d\r", $ay));
        } else {
            WriteHelper::writeStringUtf8($f, sprintf("AY:-%5d\r", abs($ay)));
        }

        // TP is unknown.
        $tp = $pattern->getMetadata("tp", "EG/");
        WriteHelper::writeStringUtf8($f, sprintf("TP:%-32s\r", PyStr::format($tp)));

        // JC is unknown.
        $jc = "3";
        WriteHelper::writeStringUtf8($f, sprintf("JC:%s\r", $jc));

        // DO is the thread order.
        WriteHelper::writeStringUtf8($f, "DO:");
        $threadOrder = array_fill(0, 0x100, 0);
        $index = 0;
        foreach ($pattern->stitches as $stitch) {
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($data === EmbConstant::NEEDLE_SET) {
                [, , $needle] = EmbFunctions::decodeEmbroideryCommand($stitch->command);
                $threadOrder[$index] = $needle;
                $index++;
            }
        }
        foreach ($threadOrder as $n) {
            WriteHelper::writeInt8($f, (int) $n);
        }
        WriteHelper::writeStringUtf8($f, "\r");

        // DA is the threadlist. This is not *only* the used threads but any threads in the set.
        WriteHelper::writeStringUtf8($f, "DA:");
        if (count($pattern->threadlist) > 0) {
            foreach ($pattern->threadlist as $thread) {
                WriteHelper::writeInt8($f, 0x45);
                WriteHelper::writeInt8($f, $thread->getRed());
                WriteHelper::writeInt8($f, $thread->getGreen());
                WriteHelper::writeInt8($f, $thread->getBlue());
                WriteHelper::writeInt8($f, 0x20);
            }
        }

        // Padding to 501
        for ($i = ftell($f); $i < 0x376; $i++) {
            fwrite($f, "\x20"); // space
        }

        // Seen in only some files.
        fwrite($f, "\x0d\x1A");

        // Pad to the end of the header.
        for ($i = ftell($f); $i < 0x600; $i++) {
            fwrite($f, "\x20"); // space
        }
        // END HEADER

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

            if ($data === EmbConstant::STITCH) {
                $cmd = 0x80;
                fwrite($f, chr($dx & 0xFF) . chr((-$dy) & 0xFF) . chr($cmd));
            } elseif ($data === EmbConstant::JUMP) {
                $cmd = 0x90;
                fwrite($f, chr($dx & 0xFF) . chr((-$dy) & 0xFF) . chr($cmd));
            } elseif ($data === EmbConstant::STOP) {
                $cmd = 0x40;
                fwrite($f, chr($dx & 0xFF) . chr((-$dy) & 0xFF) . chr($cmd));
            } elseif ($data === EmbConstant::TRIM) {
                $cmd = 0x86;
                fwrite($f, chr($dx & 0xFF) . chr((-$dy) & 0xFF) . chr($cmd));
            } elseif ($data === EmbConstant::NEEDLE_SET) {
                $cmd = 0x81;
                fwrite($f, chr($dx & 0xFF) . chr((-$dy) & 0xFF) . chr($cmd));
            } elseif ($data === EmbConstant::END) {
                $cmd = 0x8F;
                fwrite($f, chr($dx & 0xFF) . chr((-$dy) & 0xFF) . chr($cmd));
                break;
            }
        }
        // Terminal character.
        fwrite($f, "\x1a");
    }

    /**
     * @param array<string, mixed>|null $settings
     */
    public static function writeCt0(EmbPattern $pattern, string $filename, ?array $settings = null): void
    {
        $f = @fopen($filename, 'wb');
        if ($f === false) {
            throw new \RuntimeException("Could not open '{$filename}' for writing");
        }
        try {
            self::writeCt0Internal($pattern, $f, $settings);
        } finally {
            fclose($f);
        }
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    private static function writeCt0Internal(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        WriteHelper::writeStringUtf8($f, "TAJ-DGML-PULSE  1-1A 2060(550.0");
        WriteHelper::writeInt8($f, 0x81);
        WriteHelper::writeStringUtf8($f, "~400.0)S         2.00");
        for ($i = ftell($f); $i < 0x60; $i++) {
            fwrite($f, "\x20");
        }
        WriteHelper::writeStringUtf8($f, "DC1:100\rDC2:100\rDC3:  0\rDC4:N\rDC5:S\r");
        for ($i = ftell($f); $i < 0x108; $i++) {
            fwrite($f, "\x20");
        }
        WriteHelper::writeStringUtf8($f, "NS1:11");
        $index = 0;
        foreach ($pattern->stitches as $stitch) {
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($data === EmbConstant::NEEDLE_SET) {
                [, , $needle] = EmbFunctions::decodeEmbroideryCommand($stitch->command);
                // Write the needle as decimal ASCII. Upstream wrote a
                // single byte needle+0x30, so needles 10-15 produced
                // ':'-?' and Tajima machines read needle 1.
                WriteHelper::writeStringUtf8($f, (string) ($needle ?? 0));
                WriteHelper::writeInt8($f, 0x31);
                $index++;
            }
        }
        for ($i = ftell($f); $i < 0x30D; $i++) {
            fwrite($f, "\x20");
        }
        WriteHelper::writeStringUtf8($f, "\rRP0:N\rRP1:  \rRP2:  \rRP3:      \rRP4:      \rRP5: \rRP6: \rRP7: \rST1:");
        for ($i = ftell($f); $i < 0x434; $i++) {
            fwrite($f, "\x20");
        }
        WriteHelper::writeStringUtf8($f, "ST0:0\rAO1:0\rAO2:0\rAO3:0\rOF1:            \rOF2:            \rOF3:            \rNS2:");
        for ($i = 0; $i < $index; $i++) {
            WriteHelper::writeInt8($f, 0x30);
        }
        for ($i = ftell($f); $i < 0x583; $i++) {
            fwrite($f, "\x20");
        }
        WriteHelper::writeStringUtf8($f, "\rNS3:");
        for ($i = ftell($f); $i < 0x778; $i++) {
            fwrite($f, "\x20");
        }
        WriteHelper::writeStringUtf8($f, "\r\x1A");
        for ($i = ftell($f); $i < 0x790; $i++) {
            fwrite($f, "\x20");
        }
    }
}
