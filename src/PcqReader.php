<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PcqReader.py (identical to PcdReader upstream).
 */
final class PcqReader
{
    public const float PC_SIZE_CONVERSION_RATIO = 5.0 / 3.0;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function readPcFile($f, EmbPattern $out, ?array $settings = null): void
    {
        $version = ReadHelper::readInt8($f);
        $hoopSize = ReadHelper::readInt8($f);
        // 0 for PCD,
        // 1 for PCQ (MAXI),
        // 2 for PCS small hoop(80x80),
        // 3 for PCS with large hoop.
        $colorCount = ReadHelper::readInt16le($f) ?? 0;
        for ($i = 0; $i < $colorCount; $i++) {
            $thread = new EmbThread();
            $thread->color = ReadHelper::readInt24be($f) ?? 0;
            $out->addThread($thread);
            fseek($f, 1, SEEK_CUR);
        }

        $stitchCount = ReadHelper::readInt16le($f);
        while (true) {
            $c0 = ReadHelper::readInt8($f);
            $x = ReadHelper::readInt24le($f) ?? 0;
            $c1 = ReadHelper::readInt8($f);
            $y = ReadHelper::readInt24le($f) ?? 0;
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
