<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/JefWriter.py.
 */
final class JefWriter
{
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_JUMP;
    public const bool FULL_JUMP = true;
    public const bool ROUND = true;
    public const int MAX_JUMP_DISTANCE = 127;
    public const int MAX_STITCH_DISTANCE = 127;

    // These are in mm, embroidery units are 1/10 mm
    public const int HOOP_110X110 = 0;
    public const int HOOP_50X50 = 1;
    public const int HOOP_140X200 = 2;
    public const int HOOP_126X110 = 3;
    public const int HOOP_200X200 = 4;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $trims = false;
        $commandCountMax = 3;

        $dateString = date("YmdHis");
        if ($settings !== null) {
            $trims = $settings["trims"] ?? $trims;
            $commandCountMax = $settings["trim_at"] ?? $commandCountMax;
            $dateString = $settings["date"] ?? $dateString;
        }
        $dateString = (string) $dateString;
        if (strlen($dateString) !== 14) {
            // The JEF header has a fixed 14-byte date field; any other
            // length shifts every following field and produces a file
            // no reader (including ours) can parse back.
            throw new \InvalidArgumentException(
                "JEF 'date' setting must be exactly 14 characters (YYYYMMDDHHMMSS), got " . strlen($dateString)
            );
        }

        $pattern->fixColorCount();

        $jefThreads = EmbThreadJef::getThreadSet();
        $lastIndex = null;
        $lastThread = null;
        $palette = [];
        $colorToggled = false;
        $colorCount = 0; // Color and Stop count.
        $indexInThreadlist = 0;
        foreach ($pattern->stitches as $stitch) {
            // Iterate all stitches.
            $flags = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($flags === EmbConstant::COLOR_CHANGE || $indexInThreadlist === 0) {
                // If color change *or* initial color unset. Filler for
                // missing threads: stitch-less patterns (END/JUMP only)
                // have no threadlist entries after fixColorCount().
                $thread = $pattern->getThreadOrFiller($indexInThreadlist);
                $indexInThreadlist++;
                $colorCount++;
                $indexOfJefthread = $thread->findNearestColorIndex($jefThreads);
                if ($lastIndex === $indexOfJefthread && $lastThread !== null && !$lastThread->equals($thread)) {
                    // Last thread and current thread pigeonhole to same jefcolor.
                    // We set that thread to None. And get the second closest color.
                    $repeatedThread = $jefThreads[$indexOfJefthread];
                    $repeatedIndex = $indexOfJefthread;
                    $jefThreads[$indexOfJefthread] = null;
                    $indexOfJefthread = $thread->findNearestColorIndex($jefThreads);
                    $jefThreads[$repeatedIndex] = $repeatedThread;
                }
                $palette[] = $indexOfJefthread;
                $lastIndex = $indexOfJefthread;
                $lastThread = $thread;
                $colorToggled = false;
            }
            if ($flags === EmbConstant::STOP) {
                $colorCount++;
                $colorToggled = !$colorToggled;
                if ($colorToggled) {
                    $palette[] = 0;
                } else {
                    $palette[] = $lastIndex;
                }
            }
        }

        $offsets = 0x74 + ($colorCount * 8);
        WriteHelper::writeInt32le($f, $offsets);
        WriteHelper::writeInt32le($f, 0x14);
        WriteHelper::writeStringUtf8($f, PyStr::format($dateString));
        WriteHelper::writeInt8($f, 0);
        WriteHelper::writeInt8($f, 0);
        WriteHelper::writeInt32le($f, $colorCount);
        $pointCount = 1; // 1 command for END statement
        foreach ($pattern->stitches as $stitch) {
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($data === EmbConstant::STITCH) {
                $pointCount++;
            } elseif ($data === EmbConstant::JUMP) {
                $pointCount += 2;
            } elseif ($data === EmbConstant::TRIM) {
                if ($trims) {
                    $pointCount += 2 * $commandCountMax;
                }
            } elseif ($data === EmbConstant::COLOR_CHANGE || $data === EmbConstant::STOP) { // PATCH: INCLUDE STOP.
                $pointCount += 2;
            } elseif ($data === EmbConstant::END) {
                break;
            }
        }
        WriteHelper::writeInt32le($f, $pointCount);
        $extends = $pattern->bounds();
        // Python int(round(...)) uses banker's rounding.
        $designWidth = (int) round($extends[2] - $extends[0], 0, PHP_ROUND_HALF_EVEN);
        $designHeight = (int) round($extends[3] - $extends[1], 0, PHP_ROUND_HALF_EVEN);
        WriteHelper::writeInt32le($f, self::getJefHoopSize($designWidth, $designHeight));
        $halfWidth = (int) round($designWidth / 2, 0, PHP_ROUND_HALF_EVEN);
        $halfHeight = (int) round($designHeight / 2, 0, PHP_ROUND_HALF_EVEN);

        // distance from center of hoop.
        WriteHelper::writeInt32le($f, $halfWidth);
        WriteHelper::writeInt32le($f, $halfHeight);
        WriteHelper::writeInt32le($f, $halfWidth);
        WriteHelper::writeInt32le($f, $halfHeight);

        // distance from default 110 x 110 hoop
        $xHoopEdge = 550 - $halfWidth;
        $yHoopEdge = 550 - $halfHeight;
        self::writeHoopEdgeDistance($f, $xHoopEdge, $yHoopEdge);

        // distance from default 50 x 50 hoop
        $xHoopEdge = 250 - $halfWidth;
        $yHoopEdge = 250 - $halfHeight;
        self::writeHoopEdgeDistance($f, $xHoopEdge, $yHoopEdge);

        // distance from default 140 x 200 hoop
        $xHoopEdge = 700 - $halfWidth;
        $yHoopEdge = 1000 - $halfHeight;
        self::writeHoopEdgeDistance($f, $xHoopEdge, $yHoopEdge);

        // distance from custom hoop, but this should be accepted.
        $xHoopEdge = 700 - $halfWidth;
        $yHoopEdge = 1000 - $halfHeight;
        self::writeHoopEdgeDistance($f, $xHoopEdge, $yHoopEdge);

        foreach ($palette as $t) {
            WriteHelper::writeInt32le($f, (int) $t);
        }

        for ($i = 0; $i < $colorCount; $i++) {
            WriteHelper::writeInt32le($f, 0x0D);
        }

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
                WriteHelper::writeInt8($f, $dx);
                WriteHelper::writeInt8($f, -$dy);
                continue;
            } elseif ($data === EmbConstant::COLOR_CHANGE || $data === EmbConstant::STOP) { // PATCH INCLUDE STOP.
                fwrite($f, "\x80\x01");
                WriteHelper::writeInt8($f, $dx);
                WriteHelper::writeInt8($f, -$dy);
                continue;
            } elseif ($data === EmbConstant::TRIM) {
                if ($trims) { // command trim.
                    fwrite($f, str_repeat("\x80\x02\x00\x00", $commandCountMax));
                }
                continue;
            } elseif ($data === EmbConstant::JUMP) {
                fwrite($f, "\x80\x02");
                WriteHelper::writeInt8($f, $dx);
                WriteHelper::writeInt8($f, -$dy);
                continue;
            } elseif ($data === EmbConstant::END) {
                break;
            }
        }
        fwrite($f, "\x80\x10");
    }

    public static function getJefHoopSize(int $width, int $height): int
    {
        if ($width < 500 && $height < 500) {
            return self::HOOP_50X50;
        }
        if ($width < 1260 && $height < 1100) {
            return self::HOOP_126X110;
        }
        if ($width < 1400 && $height < 2000) {
            return self::HOOP_140X200;
        }
        if ($width < 2000 && $height < 2000) {
            return self::HOOP_200X200;
        }
        return self::HOOP_110X110;
    }

    /** @param resource $f */
    public static function writeHoopEdgeDistance($f, int $xHoopEdge, int $yHoopEdge): void
    {
        if (min($xHoopEdge, $yHoopEdge) >= 0) {
            WriteHelper::writeInt32le($f, $xHoopEdge); // left
            WriteHelper::writeInt32le($f, $yHoopEdge); // top
            WriteHelper::writeInt32le($f, $xHoopEdge); // right
            WriteHelper::writeInt32le($f, $yHoopEdge); // bottom
        } else {
            WriteHelper::writeInt32le($f, -1);
            WriteHelper::writeInt32le($f, -1);
            WriteHelper::writeInt32le($f, -1);
            WriteHelper::writeInt32le($f, -1);
        }
    }
}
