<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PcmReader.py.
 */
final class PcmReader
{
    public const float PC_SIZE_CONVERSION_RATIO = 5.0 / 3.0;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function readPcFile($f, EmbPattern $out, ?array $settings = null): void
    {
        $pcmThreads = [
            ["color" => 0x000000, "description" => "PCM Color 1"],
            ["color" => 0x000080, "description" => "PCM Color 2"],
            ["color" => 0x0000FF, "description" => "PCM Color 3"],
            ["color" => 0x008080, "description" => "PCM Color 4"],
            ["color" => 0x00FFFF, "description" => "PCM Color 5"],
            ["color" => 0x800080, "description" => "PCM Color 6"],
            ["color" => 0xFF00FF, "description" => "PCM Color 7"],
            ["color" => 0x800000, "description" => "PCM Color 8"],
            ["color" => 0xFF0000, "description" => "PCM Color 9"],
            ["color" => 0x008000, "description" => "PCM Color 10"],
            ["color" => 0x00FF00, "description" => "PCM Color 11"],
            ["color" => 0x808000, "description" => "PCM Color 12"],
            ["color" => 0xFFFF00, "description" => "PCM Color 13"],
            ["color" => 0x808080, "description" => "PCM Color 14"],
            ["color" => 0xC0C0C0, "description" => "PCM Color 15"],
            ["color" => 0xFFFFFF, "description" => "PCM Color 16"],
        ];

        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        fseek($f, $base + 2, SEEK_SET);

        $colors = ReadHelper::readInt16be($f);
        if ($colors === null) {
            return; // File is blank.
        }
        for ($i = 0; $i < $colors; $i++) {
            $colorIndex = ReadHelper::readInt16be($f) ?? 0;
            // Wrap out-of-range chart indexes (upstream IndexErrors).
            $thread = $pcmThreads[$colorIndex % count($pcmThreads)];
            $out->addThread($thread);
        }

        $stitchCount = ReadHelper::readInt16be($f);
        while (true) {
            $x = ReadHelper::readInt24be($f) ?? 0;
            $c0 = ReadHelper::readInt8($f);
            $y = ReadHelper::readInt24be($f) ?? 0;
            $c1 = ReadHelper::readInt8($f);
            $ctrl = ReadHelper::readInt8($f);
            if ($ctrl === null) {
                break;
            }
            $x = ReadHelper::signed24($x);
            $y = -ReadHelper::signed24($y);
            $x *= self::PC_SIZE_CONVERSION_RATIO;
            $y *= self::PC_SIZE_CONVERSION_RATIO;
            if ($ctrl === 0x00) {
                $out->stitchAbs($x, $y);
                continue;
            }
            if (($ctrl & 0x01) !== 0) {
                $out->colorChange();
                continue;
            }
            if (($ctrl & 0x04) !== 0) {
                $out->moveAbs($x, $y);
                continue;
            }
            break; // Uncaught Control
        }
        $out->end();
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        self::readPcFile($f, $out);
    }
}
