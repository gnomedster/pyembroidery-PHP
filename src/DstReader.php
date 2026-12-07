<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/DstReader.py.
 */
final class DstReader
{
    private static function getbit(int $b, int $pos): int
    {
        return ($b >> $pos) & 1;
    }

    public static function decodeDx(int $b0, int $b1, int $b2): int
    {
        $x = 0;
        $x += self::getbit($b2, 2) * 81;
        $x += self::getbit($b2, 3) * -81;
        $x += self::getbit($b1, 2) * 27;
        $x += self::getbit($b1, 3) * -27;
        $x += self::getbit($b0, 2) * 9;
        $x += self::getbit($b0, 3) * -9;
        $x += self::getbit($b1, 0) * 3;
        $x += self::getbit($b1, 1) * -3;
        $x += self::getbit($b0, 0) * 1;
        $x += self::getbit($b0, 1) * -1;
        return $x;
    }

    public static function decodeDy(int $b0, int $b1, int $b2): int
    {
        $y = 0;
        $y += self::getbit($b2, 5) * 81;
        $y += self::getbit($b2, 4) * -81;
        $y += self::getbit($b1, 5) * 27;
        $y += self::getbit($b1, 4) * -27;
        $y += self::getbit($b0, 5) * 9;
        $y += self::getbit($b0, 4) * -9;
        $y += self::getbit($b1, 7) * 3;
        $y += self::getbit($b1, 6) * -3;
        $y += self::getbit($b0, 7) * 1;
        $y += self::getbit($b0, 6) * -1;
        return -$y;
    }

    private static function processHeaderInfo(EmbPattern $out, string $prefix, string $value): void
    {
        if ($prefix === "LA") {
            $out->metadata("name", $value);
        } elseif ($prefix === "AU") {
            $out->metadata("author", $value);
        } elseif ($prefix === "CP") {
            $out->metadata("copyright", $value);
        } elseif ($prefix === "TC") {
            $values = array_map(fn($x) => trim($x), explode(",", $value));
            $out->addThread(["hex" => $values[0] ?? '', "description" => $values[1] ?? '', "catalog" => $values[2] ?? '']);
        } else {
            $out->metadata($prefix, $value);
        }
    }

    /**
     * @param resource $f
     */
    public static function dstReadHeader($f, EmbPattern $out): void
    {
        $header = ReadHelper::readBytes($f, 512);
        $start = 0;
        $len = strlen($header);
        for ($i = 0; $i < $len; $i++) {
            $element = ord($header[$i]);
            if ($element === 13 || $element === 10) { // 13 =='\r', 10 = '\n'
                $end = $i;
                $data = substr($header, $start, $end - $start);
                $start = $end;
                if (mb_check_encoding($data, 'UTF-8')) {
                    $line = trim($data);
                    if (strlen($line) > 3) {
                        self::processHeaderInfo($out, trim(substr($line, 0, 2)), trim(substr($line, 3)));
                    }
                }
                // Non-utf8 information. See #83: continue
            }
        }
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function dstReadStitches($f, EmbPattern $out, ?array $settings = null): void
    {
        $sequinMode = false;
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $b0 = ord($bytes[0]);
            $b1 = ord($bytes[1]);
            $b2 = ord($bytes[2]);
            $dx = self::decodeDx($b0, $b1, $b2);
            $dy = self::decodeDy($b0, $b1, $b2);
            if (($b2 & 0b11110011) === 0b11110011) {
                break;
            } elseif (($b2 & 0b11000011) === 0b11000011) {
                $out->colorChange($dx, $dy);
            } elseif (($b2 & 0b01000011) === 0b01000011) {
                $out->sequinMode($dx, $dy);
                $sequinMode = !$sequinMode;
            } elseif (($b2 & 0b10000011) === 0b10000011) {
                if ($sequinMode) {
                    $out->sequinEject($dx, $dy);
                } else {
                    $out->move($dx, $dy);
                }
            } else {
                $out->stitch($dx, $dy);
            }
        }
        $out->end();

        $countMax = 3;
        $clipping = true;
        $trimDistance = null;
        if ($settings !== null) {
            // array_key_exists (not ??): explicit nulls in Python settings win.
            $countMax = array_key_exists("trim_at", $settings) ? $settings["trim_at"] : $countMax;
            $trimDistance = array_key_exists("trim_distance", $settings) ? $settings["trim_distance"] : $trimDistance;
            $clipping = array_key_exists("clipping", $settings) ? $settings["clipping"] : $clipping;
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
        self::dstReadHeader($f, $out);
        self::dstReadStitches($f, $out, $settings);
    }
}
