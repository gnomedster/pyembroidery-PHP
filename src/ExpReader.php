<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/ExpReader.py.
 */
final class ExpReader
{
    /**
     * @param resource $f
     */
    public static function readExpStitches($f, EmbPattern $out): void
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
            $bytes2 = ReadHelper::readBytes($f, 2); // 07 00
            if (strlen($bytes2) !== 2) {
                break;
            }
            $x = ReadHelper::signed8(ord($bytes2[0]));
            $y = -ReadHelper::signed8(ord($bytes2[1]));
            if ($control === 0x80) { // Trim
                $out->trim();
                continue;
            } elseif ($control === 0x02) {
                $out->stitch($x, $y);
                // This shouldn't exist.
                continue;
            } elseif ($control === 0x04) { // Jump
                $out->move($x, $y);
                continue;
            } elseif ($control === 0x01) { // Colorchange
                $out->colorChange();
                if ($x != 0 || $y != 0) {
                    $out->move($x, $y);
                }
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
        self::readExpStitches($f, $out);
    }
}
