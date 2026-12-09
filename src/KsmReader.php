<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/KsmReader.py.
 */
final class KsmReader
{
    /**
     * @param resource $f
     */
    public static function readKsmStitches($f, EmbPattern $out): void
    {
        $trimmed = false;
        $stitchedYet = false;
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $y = -ord($bytes[0]);
            $x = ord($bytes[1]);
            $ctrl = ord($bytes[2]);

            if (($ctrl & 0x40) !== 0) {
                $x = -$x;
            }
            if (($ctrl & 0x20) !== 0) {
                $y = -$y;
            }

            $ctrl &= 0b11111;
            if ($x != 0 || $y != 0) {
                if ($trimmed) { // any x, y gets executed regardless.
                    $out->move($x, $y);
                } else {
                    $out->stitch($x, $y);
                    $stitchedYet = true;
                }
            }

            if ($ctrl === 0x00) {
                continue;
            }

            if ($ctrl === 0x07 || $ctrl === 0x13 || $ctrl === 0x1D) {
                if ($stitchedYet) {
                    $out->trim();
                }
                $trimmed = true;
                continue;
            }
            if ($ctrl >= 0x17 && $ctrl <= 0x19) { // start sewing again.
                $trimmed = false;
                continue;
            }
            if ($ctrl >= 0x0B && $ctrl <= 0x12) {
                $needle = $ctrl - 0x0A;
                $out->needleChange($needle);
                $trimmed = true;
                continue;
            }
            if ($ctrl === 0x05) {
                $out->stop();
                continue;
            }
            if ($ctrl === 0x1B) { // Called before end command
                $trimmed = false;
                continue;
            }
            if ($ctrl === 0x08) { // End command #88 zero direction.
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
        fseek($f, $base + 0x200, SEEK_SET);
        self::readKsmStitches($f, $out);
    }
}
