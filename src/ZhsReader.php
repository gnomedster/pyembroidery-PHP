<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/ZhsReader.py.
 */
final class ZhsReader
{
    /**
     * @param resource $f
     */
    public static function readZhsStitches($f, EmbPattern $out): void
    {
        $xx = 0;
        $yy = 0;
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $b0 = ord($bytes[0]);
            $b1 = ord($bytes[1]);
            $b2 = ord($bytes[2]);
            $ctrl = $b0;
            if ($ctrl === 0x10) {
                // Checksum
                continue;
            }
            // x
            $x = 0;
            $x += $b1 & 0b00000001;
            $x += $b2 & 0b00000010;
            $x += $b1 & 0b00000100;
            $x += $b2 & 0b00001000;
            $x += $b1 & 0b00010000;
            $x += $b2 & 0b00100000;
            $x += $b1 & 0b01000000;
            $x += $b2 & 0b10000000;
            $x = ReadHelper::signed8($x);
            if ($x >= 63) {
                $x += 1;
            }
            if ($x <= -63) {
                $x -= 1;
            }

            // y
            $y = 0;
            $y += $b2 & 0b00000001;
            $y += $b1 & 0b00000010;
            $y += $b2 & 0b00000100;
            $y += $b1 & 0b00001000;
            $y += $b2 & 0b00010000;
            $y += $b1 & 0b00100000;
            $y += $b2 & 0b01000000;
            $y += $b1 & 0b10000000;

            $y = ReadHelper::signed8($y);
            if ($y >= 63) {
                $y += 1;
            }
            if ($y <= -63) {
                $y -= 1;
            }

            $xx += $x;
            $yy += $y;
            if ($ctrl === 0x41) {
                // Still unmapped.
            } elseif ($ctrl === 0x02) {
                $out->stitch($xx, -$yy);
                $xx = 0;
                $yy = 0;
                continue;
            } elseif ($ctrl === 0x01) {
                $out->move($xx, -$yy);
                $xx = 0;
                $yy = 0;
                continue;
            } elseif ($ctrl === 0x04) {
                $xx = 0;
                $yy = 0;
                $out->colorChange();
                continue;
            } elseif ($ctrl === 0x80) {
                break;
            }
        }
        $out->end();
    }

    /**
     * @param resource $f
     */
    public static function readZhsHeader($f, EmbPattern $out): void
    {
        $colorCount = ReadHelper::readInt8($f) ?? 0;
        for ($i = 0; $i < $colorCount; $i++) {
            $out->addThread(ReadHelper::readInt24be($f) ?? 0);
        }
        $length = ReadHelper::readInt16le($f) ?? 0;
        $threadData = ReadHelper::readString8($f, $length) ?? '';
        $threads = explode("&$", $threadData);
        try {
            foreach (array_slice($threads, 1) as $i => $data) {
                if (!isset($out->threadlist[$i])) {
                    break; // IndexError in upstream try
                }
                $thread = $out->threadlist[$i];
                $parts = explode("&#", $data);
                try {
                    if (strlen($parts[0] ?? '') > 0) {
                        $thread->chart = $parts[0];
                    }
                    if (strlen($parts[1] ?? '') > 0) {
                        $thread->description = $parts[1];
                    }
                    if (strlen($parts[2] ?? '') > 3) {
                        $thread->catalogNumber = substr($parts[2], 0, -2);
                    }
                } catch (\Throwable) {
                    // IndexError: pass
                }
            }
        } catch (\Throwable) {
            // IndexError: pass
        }
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        fseek($f, $base + 0x0F, SEEK_SET);
        $stitchStartPosition = ReadHelper::readInt32le($f) ?? 0;
        $headerStartPosition = ReadHelper::readInt32le($f) ?? 0;
        fseek($f, $base + $headerStartPosition, SEEK_SET);
        self::readZhsHeader($f, $out);
        fseek($f, $base + $stitchStartPosition, SEEK_SET);
        self::readZhsStitches($f, $out);
    }
}
