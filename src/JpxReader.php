<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/JpxReader.py.
 */
final class JpxReader
{
    /**
     * @param resource $f
     */
    public static function readJpxStitches($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 2);
            if (strlen($bytes) !== 2) {
                break;
            }
            $b0 = ord($bytes[0]);
            $b1 = ord($bytes[1]);
            if ($b0 !== 0x80) {
                $x = ReadHelper::signed8($b0);
                $y = -ReadHelper::signed8($b1);
                $out->stitch($x, $y);
                continue;
            }
            $ctrl = $b1;
            $bytes2 = ReadHelper::readBytes($f, 2);
            if (strlen($bytes2) !== 2) {
                break;
            }
            $x = ReadHelper::signed8(ord($bytes2[0]));
            $y = -ReadHelper::signed8(ord($bytes2[1]));
            if ($ctrl === 0x02) {
                $out->move($x, $y);
                continue;
            }
            if ($ctrl === 0x01) { // Colorchange
                $out->colorChange();
                if ($x != 0 && $y != 0) {
                    $out->move($x, $y);
                }
                continue;
            }
            if ($ctrl === 0x10) {
                break;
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
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        $stitchStartPosition = ReadHelper::readInt32le($f) ?? 0;
        fseek($f, 0x1C, SEEK_CUR);
        $colors = ReadHelper::readInt32le($f) ?? 0;
        fseek($f, 0x18, SEEK_CUR);
        for ($i = 0; $i < $colors; $i++) {
            $colorIndex = ReadHelper::readInt32le($f);
            if ($colorIndex === null) {
                break;
            }
            // Deterministic placeholder: the JPX colour index has no
            // published palette, so upstream invents a *random* colour
            // per read. We keep the index as the description on black.
            $out->addThread(["color" => 0x000000, "name" => "JPX index " . $colorIndex]);
        }
        fseek($f, $base + $stitchStartPosition, SEEK_SET);
        self::readJpxStitches($f, $out);
    }
}
