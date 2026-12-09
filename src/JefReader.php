<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/JefReader.py.
 */
final class JefReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function readJefStitches($f, EmbPattern $out, ?array $settings = null): void
    {
        $colorIndex = 1;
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
            if ($ctrl === 0x01) {
                // PATCH: None means stop since it was color #0
                if (($out->threadlist[$colorIndex] ?? null) === null) {
                    $out->stop(0, 0);
                    array_splice($out->threadlist, $colorIndex, 1);
                } else {
                    $out->colorChange(0, 0);
                    $colorIndex++;
                }
                continue;
            }
            if ($ctrl === 0x10) {
                break;
            }
            break; // Uncaught Control
        }
        $out->end(0, 0);

        $clipping = true;
        $trims = false;
        $countMax = null;
        $trimDistance = 3.0;
        if ($settings !== null) {
            // array_key_exists (not ??): Python dict.get returns an explicit
            // null value (e.g. trim_distance=None disables trim synthesis).
            $countMax = array_key_exists("trim_at", $settings) ? $settings["trim_at"] : $countMax;
            $trims = array_key_exists("trims", $settings) ? $settings["trims"] : $trims;
            $trimDistance = array_key_exists("trim_distance", $settings) ? $settings["trim_distance"] : $trimDistance;
            $clipping = array_key_exists("clipping", $settings) ? $settings["clipping"] : $clipping;
        }
        if ($trims && $countMax === null) {
            $countMax = 3;
        }
        if ($trimDistance !== null) {
            $trimDistance *= 10; // Pixels per mm. Native units are 1/10 mm.
        }
        $out->interpolateTrims($countMax, $trimDistance, $clipping);
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        $jefThreads = EmbThreadJef::getThreadSet();
        $stitchOffset = ReadHelper::readInt32le($f);
        fseek($f, 20, SEEK_CUR);
        $countColors = ReadHelper::readInt32le($f) ?? 0;
        fseek($f, 88, SEEK_CUR);

        for ($i = 0; $i < $countColors; $i++) {
            $rawIndex = ReadHelper::readInt32le($f);
            if ($rawIndex === null) {
                // Truncated/corrupt colour table: stop instead of
                // inventing colour 0 forever (a crafted count field
                // otherwise loops for minutes allocating gigabytes).
                break;
            }
            $index = abs($rawIndex);
            if ($index === 0) {
                // Patch: If we have color 0. Go ahead and set that to None.
                $out->threadlist[] = null;
            } else {
                $out->addThread($jefThreads[$index % count($jefThreads)]);
            }
        }

        fseek($f, $base + ($stitchOffset ?? 0), SEEK_SET);
        self::readJefStitches($f, $out, $settings);
    }
}
