<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Writer for Husqvarna HUS files - the inverse of HusReader, which
 * upstream ships without a writer (upstream issue #80). The three
 * stitch streams (commands, x deltas, y deltas) are compressed with
 * EmbCompress::compress(), now a real encoder.
 *
 * Command bytes (mirroring HusReader): 0x80 stitch, 0x81 jump,
 * 0x84 colour change, 0x88 trim, 0x90 end. STOP and NEEDLE_SET are
 * written as colour changes (HUS has no stop/needle codes); speed
 * commands are dropped (WRITES_SPEEDS=false).
 */
final class HusWriter
{
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_JUMP;
    public const bool FULL_JUMP = true;
    public const bool ROUND = true;
    public const bool WRITES_SPEEDS = false;
    public const int MAX_JUMP_DISTANCE = 127;
    public const int MAX_STITCH_DISTANCE = 127;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $pattern->fixColorCount();

        $commands = '';
        $xs = '';
        $ys = '';
        $xx = 0;
        $yy = 0;
        $ended = false;
        foreach ($pattern->stitches as $stitch) {
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            $dx = (int) round($stitch->x - $xx, 0, PHP_ROUND_HALF_EVEN);
            $dy = (int) round($stitch->y - $yy, 0, PHP_ROUND_HALF_EVEN);
            $xx += $dx;
            $yy += $dy;

            $cmd = match ($data) {
                EmbConstant::STITCH => 0x80,
                EmbConstant::JUMP => 0x81,
                EmbConstant::COLOR_CHANGE, EmbConstant::STOP, EmbConstant::NEEDLE_SET => 0x84,
                EmbConstant::TRIM => 0x88,
                EmbConstant::SEQUIN_EJECT => 0x81,
                EmbConstant::END => 0x90,
                default => null, // speeds, sequin mode, middle-level: skipped
            };
            if ($cmd === null) {
                continue;
            }
            $commands .= chr($cmd);
            $xs .= chr($dx & 0xFF);
            $ys .= chr((-$dy) & 0xFF);
            if ($cmd === 0x90) {
                $ended = true;
                break;
            }
        }
        if (!$ended) {
            $commands .= chr(0x90);
            $xs .= "\x00";
            $ys .= "\x00";
        }

        $commandCompressed = EmbCompress::compress($commands);
        $xCompressed = EmbCompress::compress($xs);
        $yCompressed = EmbCompress::compress($ys);

        $husThreads = EmbThreadHus::getThreadSet();
        $palette = EmbThread::buildPalette($husThreads, $pattern->threadlist);
        $colorIndexes = [];
        foreach ($palette as $idx) {
            $colorIndexes[] = $idx ?? 0;
        }

        $extends = $pattern->bounds();
        $clamp16 = fn(float|int $v): int => max(-32768, min(32767, (int) $v));

        $headerSize = 42 + 2 * count($colorIndexes);
        $commandOffset = $headerSize;
        $xOffset = $commandOffset + strlen($commandCompressed);
        $yOffset = $xOffset + strlen($xCompressed);

        WriteHelper::writeInt32le($f, 0); // magic (reader discards)
        WriteHelper::writeInt32le($f, strlen($commands)); // number of stitches incl. END token
        WriteHelper::writeInt32le($f, count($colorIndexes));
        WriteHelper::writeInt16le($f, $clamp16($extends[2])); // extend pos x
        WriteHelper::writeInt16le($f, $clamp16($extends[3])); // extend pos y
        WriteHelper::writeInt16le($f, $clamp16($extends[0])); // extend neg x
        WriteHelper::writeInt16le($f, $clamp16($extends[1])); // extend neg y
        WriteHelper::writeInt32le($f, $commandOffset);
        WriteHelper::writeInt32le($f, $xOffset);
        WriteHelper::writeInt32le($f, $yOffset);
        fwrite($f, str_pad("HUS", 8, "\x00"));
        WriteHelper::writeInt16le($f, 0);
        foreach ($colorIndexes as $idx) {
            WriteHelper::writeInt16le($f, $idx);
        }

        fwrite($f, $commandCompressed);
        fwrite($f, $xCompressed);
        fwrite($f, $yCompressed);
    }
}
