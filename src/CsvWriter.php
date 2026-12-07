<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/CsvWriter.py (lossless when ENCODE=false).
 */
final class CsvWriter
{
    public const bool ENCODE = false;
    public const bool WRITES_SPEEDS = true;
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_UTILIZE;

    /**
     * @param resource $f
     * @param iterable<mixed> $values
     */
    private static function csv($f, iterable $values): void
    {
        $string = "";
        foreach ($values as $v) {
            if (strlen($string) > 0) {
                $string .= ",";
            }
            $string .= '"' . PyStr::format(is_array($v) ? json_encode($v) : $v) . '"';
        }
        WriteHelper::writeStringUtf8($f, $string . "\n");
    }

    private static function distance(float|int $dx, float|int $dy): float
    {
        $dx *= $dx;
        $dy *= $dy;
        return sqrt($dx + $dy);
    }

    private static function angle(float|int $dx, float|int $dy): float
    {
        $tau = M_PI * 2;
        $angle = atan2((float) $dy, (float) $dx);
        $angle += $tau / 2;
        $angle /= $tau;
        return $angle;
    }

    /**
     * @param resource $f
     */
    private static function decodedName(array $names, int $data): string
    {
        $command = EmbFunctions::decodeEmbroideryCommand($data);
        if (!isset($names[$command[0]])) {
            return "UNKNOWN " . $data;
        }
        $name = $names[$command[0]];
        if ($command[1] !== null) {
            $name .= " t" . $command[1];
        }
        if ($command[2] !== null) {
            $name .= " n" . $command[2];
        }
        if ($command[3] !== null) {
            $name .= " o" . $command[3];
        }
        return $name;
    }

    /** @param resource $f */
    private static function writeData(EmbPattern $pattern, $f): void
    {
        $names = EmbFunctions::getCommonNameDictionary();
        $extends = $pattern->bounds();
        $width = $extends[2] - $extends[0];
        $height = $extends[3] - $extends[1];

        self::csv($f, ["#", "[VAR_NAME]", "[VAR_VALUE]"]);
        self::csv($f, [">", "STITCH_COUNT:", PyStr::format($pattern->countStitches())]);
        self::csv($f, [">", "THREAD_COUNT:", PyStr::format($pattern->countColorChanges())]);
        self::csv($f, [">", "NEEDLE_COUNT:", PyStr::format($pattern->countNeedleSets())]);
        self::csv($f, [">", "EXTENTS_LEFT:", PyStr::format($extends[0])]);
        self::csv($f, [">", "EXTENTS_TOP:", PyStr::format($extends[1])]);
        self::csv($f, [">", "EXTENTS_RIGHT:", PyStr::format($extends[2])]);
        self::csv($f, [">", "EXTENTS_BOTTOM:", PyStr::format($extends[3])]);
        self::csv($f, [">", "EXTENTS_WIDTH:", PyStr::format($width)]);
        self::csv($f, [">", "EXTENTS_HEIGHT:", PyStr::format($height)]);

        $stitchCounts = [];
        foreach ($pattern->stitches as $s) {
            $command = $s->command & EmbConstant::COMMAND_MASK;
            $stitchCounts[$command] = ($stitchCounts[$command] ?? 0) + 1;
        }

        if (count($stitchCounts) !== 0) {
            foreach ($stitchCounts as $theKey => $theValue) {
                $masked = $theKey & EmbConstant::COMMAND_MASK;
                $name = isset($names[$masked]) ? "COMMAND_" . $names[$masked] : "COMMAND_UNKNOWN_" . $theKey;
                self::csv($f, [">", $name, (string) $theValue]);
            }
        }

        WriteHelper::writeStringUtf8($f, "\n");
    }

    /** @param resource $f */
    private static function writeMetadata(EmbPattern $pattern, $f): void
    {
        if (count($pattern->extras) > 0) {
            self::csv($f, ["#", "[METADATA_NAME]", "[METADATA]"]);
            foreach ($pattern->extras as $theKey => $theValue) {
                if (is_array($theValue)) {
                    // tuple-form graphic (upstream: isinstance(the_value, tuple))
                    $theValue = "\n" . PecGraphics::getGraphicAsString($theValue);
                }
                self::csv($f, ["@", (string) $theKey, PyStr::format($theValue)]);
            }
            WriteHelper::writeStringUtf8($f, "\n");
        }
    }

    /** @param resource $f */
    private static function writeThreads(EmbPattern $pattern, $f): void
    {
        if (count($pattern->threadlist) > 0) {
            self::csv($f, ["#", "[THREAD_NUMBER]", "[HEX_COLOR]", "[DESCRIPTION]", "[BRAND]", "[CATALOG_NUMBER]", "[DETAILS]", "[WEIGHT]"]);
            foreach ($pattern->threadlist as $i => $thread) {
                self::csv($f, [
                    "$",
                    (string) $i,
                    $thread->hexColor(),
                    $thread->description,
                    $thread->brand,
                    $thread->catalogNumber,
                    $thread->details,
                    $thread->weight,
                ]);
            }
            WriteHelper::writeStringUtf8($f, "\n");
        }
    }

    /** @param resource $f */
    private static function writeStitchesDisplacement(EmbPattern $pattern, $f): void
    {
        $names = EmbFunctions::getCommonNameDictionary();
        self::csv($f, ["#", "[STITCH_INDEX]", "[STITCH_TYPE]", "[X]", "[Y]", "[DX]", "[DY]", "[R]", "[ANGLE]"]);

        $currentX = 0;
        $currentY = 0;
        foreach ($pattern->stitches as $i => $stitch) {
            $name = self::decodedName($names, $stitch->command);
            $dx = $stitch->x - $currentX;
            $dy = $stitch->y - $currentY;
            self::csv($f, [
                "*",
                (string) $i,
                $name,
                PyStr::format($stitch->x),
                PyStr::format($stitch->y),
                PyStr::format($dx),
                PyStr::format($dy),
                PyStr::format(self::distance($dx, $dy)),
                PyStr::format(self::angle($dx, $dy)),
            ]);
            $currentX = $stitch->x;
            $currentY = $stitch->y;
        }
    }

    /** @param resource $f */
    private static function writeStitchesDeltas(EmbPattern $pattern, $f): void
    {
        $names = EmbFunctions::getCommonNameDictionary();
        self::csv($f, ["#", "[STITCH_INDEX]", "[STITCH_TYPE]", "[X]", "[Y]", "[DX]", "[DY]"]);
        $currentX = 0;
        $currentY = 0;
        foreach ($pattern->stitches as $i => $stitch) {
            $name = self::decodedName($names, $stitch->command);
            $dx = $stitch->x - $currentX;
            $dy = $stitch->y - $currentY;
            self::csv($f, ["*", (string) $i, $name, PyStr::format($stitch->x), PyStr::format($stitch->y), PyStr::format($dx), PyStr::format($dy)]);
            $currentX = $stitch->x;
            $currentY = $stitch->y;
        }
    }

    /** @param resource $f */
    private static function writeStitches(EmbPattern $pattern, $f): void
    {
        $names = EmbFunctions::getCommonNameDictionary();
        self::csv($f, ["#", "[STITCH_INDEX]", "[STITCH_TYPE]", "[X]", "[Y]"]);
        foreach ($pattern->stitches as $i => $stitch) {
            $name = self::decodedName($names, $stitch->command);
            self::csv($f, ["*", (string) $i, $name, PyStr::format($stitch->x), PyStr::format($stitch->y)]);
        }
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $version = "default";
        if ($settings !== null) {
            if (array_key_exists("deltas", $settings)) {
                $version = "delta";
            } elseif (array_key_exists("displacement", $settings)) {
                $version = "full";
            }
            $version = $settings["version"] ?? $version;
        }
        self::writeData($pattern, $f);
        self::writeMetadata($pattern, $f);
        self::writeThreads($pattern, $f);

        if (count($pattern->stitches) > 0) {
            if ($version === "full") {
                self::writeStitchesDisplacement($pattern, $f);
            } elseif ($version === "delta") {
                self::writeStitchesDeltas($pattern, $f);
            } else {
                self::writeStitches($pattern, $f);
            }
        }
    }
}
