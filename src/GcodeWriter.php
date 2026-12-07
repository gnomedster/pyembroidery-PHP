<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/GcodeWriter.py.
 */
final class GcodeWriter
{
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_STITCH;
    /** This performs a default X,Y flip. */
    public const array SCALE = [-1, -1];

    /** @param resource $f */
    private static function writeData(EmbPattern $pattern, $f): void
    {
        $bounds = array_map(fn($e) => (float) $e / 10.0, $pattern->bounds()); // convert to mm.
        $width = $bounds[2] - $bounds[0];
        $height = $bounds[3] - $bounds[1];
        $countStitches = $pattern->countStitches();
        $countThreads = $pattern->countColorChanges();

        WriteHelper::writeStringUtf8($f, sprintf("(STITCH_COUNT: %d)\n", $countStitches));
        WriteHelper::writeStringUtf8($f, sprintf("(THREAD_COUNT: %d)\n", $countThreads));
        WriteHelper::writeStringUtf8($f, sprintf("(EXTENTS_LEFT: %.3f)\n", $bounds[0]));
        WriteHelper::writeStringUtf8($f, sprintf("(EXTENTS_TOP: %.3f)\n", $bounds[1]));
        WriteHelper::writeStringUtf8($f, sprintf("(EXTENTS_RIGHT: %.3f)\n", $bounds[2]));
        WriteHelper::writeStringUtf8($f, sprintf("(EXTENTS_BOTTOM: %.3f)\n", $bounds[3]));
        WriteHelper::writeStringUtf8($f, sprintf("(EXTENTS_WIDTH: %.3f)\n", $width));
        WriteHelper::writeStringUtf8($f, sprintf("(EXTENTS_HEIGHT: %.3f)\n", $height));

        $stitchCounts = [];
        foreach ($pattern->stitches as $s) {
            $command = $s->command & EmbConstant::COMMAND_MASK;
            $stitchCounts[$command] = ($stitchCounts[$command] ?? 0) + 1;
        }

        $names = EmbFunctions::getCommonNameDictionary();
        if (count($stitchCounts) !== 0) {
            foreach ($stitchCounts as $theKey => $theValue) {
                $masked = $theKey & EmbConstant::COMMAND_MASK;
                $name = isset($names[$masked]) ? "COMMAND_" . $names[$masked] : "COMMAND_UNKNOWN_" . $theKey;
                WriteHelper::writeStringUtf8($f, sprintf("(%s: %d)\n", $name, $theValue));
            }
        }
    }

    /** @param resource $f */
    private static function writeMetadata(EmbPattern $pattern, $f): void
    {
        if (count($pattern->extras) > 0) {
            foreach ($pattern->extras as $theKey => $theValue) {
                if (is_string($theValue)) {
                    WriteHelper::writeStringUtf8($f, sprintf("(%s: %s)\n", $theKey, $theValue));
                }
            }
        }
    }

    /** @param resource $f */
    private static function writeThreads(EmbPattern $pattern, $f): void
    {
        if (count($pattern->threadlist) > 0) {
            foreach ($pattern->threadlist as $i => $thread) {
                WriteHelper::writeStringUtf8(
                    $f,
                    sprintf(
                        "(Thread%d: %s %s %s %s)\n",
                        $i,
                        $thread->hexColor(),
                        PyStr::format($thread->description),
                        PyStr::format($thread->brand),
                        PyStr::format($thread->catalogNumber)
                    )
                );
            }
        }
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $settings ??= [];
        $incrementValue = $settings["stitch_z_travel"] ?? 10.0;
        self::writeData($pattern, $f);
        self::writeMetadata($pattern, $f);
        self::writeThreads($pattern, $f);

        $z = 0.0;
        foreach ($pattern->stitches as $stitch) {
            $x = (float) $stitch->x / 10.0;
            $y = (float) $stitch->y / 10.0;
            $command = EmbFunctions::decodeEmbroideryCommand($stitch->command)[0];
            if ($command === EmbConstant::STITCH) {
                WriteHelper::writeStringUtf8($f, sprintf("G00 X%.3f Y%.3f\nG00 Z%.1f\n", $x, $y, $z));
                $z += $incrementValue;
                continue;
            } elseif ($command === EmbConstant::JUMP) {
                continue;
            } elseif ($command === EmbConstant::TRIM) {
                continue;
            } elseif ($command === EmbConstant::COLOR_CHANGE) {
                WriteHelper::writeStringUtf8($f, "M00\n");
                continue;
            } elseif ($command === EmbConstant::STOP) {
                WriteHelper::writeStringUtf8($f, "M00\n");
                continue;
            } elseif ($command === EmbConstant::END) {
                WriteHelper::writeStringUtf8($f, "M30\n");
                continue;
            }
            break; // Code shouldn't reach this point.
        }
    }
}
