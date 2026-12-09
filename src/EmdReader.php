<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/EmdReader.py.
 */
final class EmdReader
{
    /**
     * @param resource $f
     */
    public static function readEmdStitches($f, EmbPattern $out): void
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
            $control = $b1;
            if ($control === 0x80) {
                $bytes2 = ReadHelper::readBytes($f, 2);
                if (strlen($bytes2) !== 2) {
                    break;
                }
                $x = ReadHelper::signed8(ord($bytes2[0]));
                $y = -ReadHelper::signed8(ord($bytes2[1]));
                $out->move($x, $y);
                continue;
            }
            if ($control === 0x2A) {
                $out->colorChange();
                continue;
            }
            if ($control === 0x7D) {
                continue; // Dunno, occurs at position 0.
            }
            if ($control === 0xAD) {
                $out->trim();
                continue;
            }
            if ($control === 0x90) {
                $out->trim(); // Final command before returning to start.
                continue;
            } elseif ($control === 0xFD) {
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
        fseek($f, $base + 0x30, SEEK_SET);
        self::readEmdStitches($f, $out);
    }
}
