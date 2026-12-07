<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/U01Writer.py.
 */
final class U01Writer
{
    public const int THREAD_CHANGE_COMMAND = EmbConstant::NEEDLE_SET;
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_JUMP;
    public const bool WRITES_SPEEDS = true;
    public const bool FULL_JUMP = false;
    public const int MAX_JUMP_DISTANCE = 127;
    public const int MAX_STITCH_DISTANCE = 127;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $stitches = $pattern->stitches;
        $stitchCount = count($stitches);
        for ($i = 0; $i < 0x80; $i++) {
            fwrite($f, "0");
        }
        if ($stitchCount === 0) {
            return;
        }
        $extends = $pattern->bounds();
        WriteHelper::writeInt16le($f, (int) $extends[0]);
        WriteHelper::writeInt16le($f, (int) (-$extends[3]));
        WriteHelper::writeInt16le($f, (int) $extends[2]);
        WriteHelper::writeInt16le($f, (int) (-$extends[1]));
        WriteHelper::writeInt32le($f, 0); // Dunno.

        WriteHelper::writeInt32le($f, $stitchCount + 1);
        $lastStitch = $stitches[$stitchCount - 1];
        WriteHelper::writeInt16le($f, (int) $lastStitch->x);
        WriteHelper::writeInt16le($f, (int) (-$lastStitch->y));
        for ($i = ftell($f); $i < 0x100; $i++) {
            fwrite($f, "\x00");
        }
        $xx = 0;
        $yy = 0;
        $triggerFast = false;
        $triggerSlow = false;
        foreach ($stitches as $stitch) {
            $x = $stitch->x;
            $y = $stitch->y;
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            $dx = (int) round($x - $xx, 0, PHP_ROUND_HALF_EVEN);
            $dy = (int) round($y - $yy, 0, PHP_ROUND_HALF_EVEN);
            $xx += $dx;
            $yy += $dy;
            if ($data === EmbConstant::SLOW) {
                $triggerSlow = true;
                continue;
            }
            if ($data === EmbConstant::FAST) {
                $triggerFast = true;
                continue;
            }
            $cmd = 0x80;
            if ($dy >= 0) {
                $cmd |= 0x40;
            }
            if ($dx <= 0) {
                $cmd |= 0x20;
            }
            $deltaX = abs($dx);
            $deltaY = abs($dy);
            if ($data === EmbConstant::STITCH) {
                if ($triggerFast) {
                    $triggerFast = false;
                    $cmd |= 0x02;
                }
                if ($triggerSlow) {
                    $triggerSlow = false;
                    $cmd |= 0x04;
                }
                fwrite($f, chr($cmd & 0xFF) . chr($deltaY & 0xFF) . chr($deltaX & 0xFF));
            } elseif ($data === EmbConstant::JUMP) { // If you did both FAST, SLOW, and JUMP, you'd get a trim.
                if ($triggerFast) {
                    $triggerFast = false;
                    $cmd |= 0x02;
                }
                if ($triggerSlow) {
                    $triggerSlow = false;
                    $cmd |= 0x04;
                }
                $cmd |= 0x01;
                fwrite($f, chr($cmd & 0xFF) . chr($deltaY & 0xFF) . chr($deltaX & 0xFF));
            } elseif ($data === EmbConstant::STOP) {
                $cmd |= 0x08;
                fwrite($f, chr($cmd & 0xFF) . chr($deltaY & 0xFF) . chr($deltaX & 0xFF));
            } elseif ($data === EmbConstant::TRIM) {
                $cmd |= 0x07;
                fwrite($f, chr($cmd & 0xFF) . chr($deltaY & 0xFF) . chr($deltaX & 0xFF));
            } elseif ($data === EmbConstant::NEEDLE_SET) {
                $decoded = EmbFunctions::decodeEmbroideryCommand($stitch->command);
                $needle = $decoded[2] ?? 0;
                if ($needle >= 15) {
                    $needle = ($needle % 15) + 1;
                }
                $cmd |= 0x08;
                $cmd += $needle;
                fwrite($f, chr($cmd & 0xFF) . chr($deltaY & 0xFF) . chr($deltaX & 0xFF));
            } elseif ($data === EmbConstant::END) {
                break;
            }
        }
        fwrite($f, "\xF8\x00\x00");
    }
}
