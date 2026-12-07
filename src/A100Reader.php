<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/A100Reader.py.
 */
final class A100Reader
{
    /**
     * @param resource $f
     */
    public static function read100Stitches($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 4);
            if (strlen($bytes) !== 4) {
                break;
            }
            $x = ord($bytes[2]);
            $y = ord($bytes[3]);
            if ($x > 0x80) {
                $x -= 0x80;
                $x = -$x;
            }
            if ($y > 0x80) { // because 2s complement is for chumps?
                $y -= 0x80;
                $y = -$y;
            }
            if (ord($bytes[0]) === 0x61) {
                $out->stitch($x, -$y);
                continue;
            } elseif ((ord($bytes[0]) & 0x01) !== 0) {
                $out->move($x, -$y);
                continue;
            } else { // too broad of catch
                $out->colorChange();
                continue;
            }
        }
        $out->end();
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        self::read100Stitches($f, $out);
    }
}
