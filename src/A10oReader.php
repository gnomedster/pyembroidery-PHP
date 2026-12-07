<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/A10oReader.py.
 */
final class A10oReader
{
    /**
     * @param resource $f
     */
    public static function read10oSttiches($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $ctrl = ord($bytes[0]);
            $y = -ord($bytes[1]);
            $x = ord($bytes[2]);
            if (($ctrl & 0x20) !== 0) {
                $x = -$x;
            }
            if (($ctrl & 0x40) !== 0) {
                $y = -$y;
            }

            if (($ctrl & 0b11111) === 0) {
                $out->stitch($x, $y);
                continue;
            }
            if (($ctrl & 0b11111) === 0x10) {
                $out->move($x, $y);
                continue;
            }
            if ($ctrl === 0x8A) {
                // Start.
                continue;
            }
            if ($ctrl === 0x85) {
                $out->colorChange();
                continue;
            }
            if ($ctrl === 0x82) {
                $out->stop();
                continue;
            }
            if ($ctrl === 0x81) {
                $out->trim();
                continue;
            }
            if ($ctrl === 0x87) {
                break;
            }
            break; // Unknown Control
        }
        $out->end();
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        self::read10oSttiches($f, $out);
    }
}
