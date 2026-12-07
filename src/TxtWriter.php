<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/TxtWriter.py.
 */
final class TxtWriter
{
    public const bool WRITE_FILE_IN_TEXT_MODE = true;

    /** @param resource $f */
    private static function writeMimic(EmbPattern $pattern, $f): void
    {
        $embModConvert = [
            EmbConstant::STITCH => 0,
            EmbConstant::JUMP => 1,
            EmbConstant::TRIM => 2,
            EmbConstant::STOP => 4,
            EmbConstant::COLOR_CHANGE => 4,
            EmbConstant::NEEDLE_SET => 4,
            EmbConstant::SEQUIN_MODE => 8,
            EmbConstant::SEQUIN_EJECT => 8,
            EmbConstant::END => 16,
            // define NORMAL              0 /* stitch to (xx, yy) */
            // define JUMP                1 /* move to(xx, yy) */
            // define TRIM                2 /* trim + move to(xx, yy) */
            // define STOP                4 /* pause machine for thread change */
            // define SEQUIN              8 /* sequin */
            // define END                 16 /* end of program */
        ];
        $color = 0;
        foreach ($pattern->stitches as $stitch) {
            $xx = $stitch->x;
            $yy = $stitch->y;
            $flags = $stitch->command;
            if (($flags & EmbConstant::COMMAND_MASK) === EmbConstant::COLOR_CHANGE) {
                $color++;
            }
            $masked = $flags & EmbConstant::COMMAND_MASK;
            if (!isset($embModConvert[$masked])) {
                throw new \InvalidArgumentException("Unknown command {$masked} in TxtWriter mimic mode");
            }
            $flags = $embModConvert[$masked];
            $txtLine = sprintf("%.1f,%.1f color:%d flags:%s\n", $xx / 10.0, $yy / 10.0, $color, $flags);
            WriteHelper::writeStringUtf8($f, $txtLine);
        }
    }

    /** @param resource $f */
    private static function writeNormal(EmbPattern $pattern, $f): void
    {
        $names = EmbFunctions::getCommonNameDictionary();
        $colorIndex = 0;
        $color = $pattern->getThreadOrFiller($colorIndex)->color;
        foreach ($pattern->stitches as $stitch) {
            $xx = $stitch->x;
            $yy = $stitch->y;
            $flags = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($flags === EmbConstant::COLOR_CHANGE) {
                $color = $pattern->getThreadOrFiller($colorIndex)->color;
            }
            if (!isset($names[$flags])) {
                throw new \InvalidArgumentException("Unknown command {$flags} in TxtWriter");
            }
            $namedCommand = $names[$flags];
            $txtLine = sprintf("%.1f,%.1f color:%d command:%s flags:%d\n", $xx, $yy, $color, $namedCommand, $flags);
            WriteHelper::writeStringUtf8($f, $txtLine);
        }
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $mimic = false;
        if ($settings !== null) {
            if (array_key_exists("mimic", $settings)) {
                $mimic = true;
            }
            $version = $settings["version"] ?? "default";
            if ($version !== "default") {
                $mimic = true;
            }
        }
        if ($mimic) {
            self::writeMimic($pattern, $f);
        } else {
            self::writeNormal($pattern, $f);
        }
    }
}
