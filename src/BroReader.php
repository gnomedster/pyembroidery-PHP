<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/BroReader.py. ("Do you even embroider .bro?")
 */
final class BroReader
{
    /**
     * @param resource $f
     */
    public static function readBroStitches($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 2);
            if (strlen($bytes) !== 2) {
                break;
            }
            $b0 = ord($bytes[0]);
            $b1 = ord($bytes[1]);
            if ($b0 !== 0x80) {
                $out->stitch(ReadHelper::signed8($b0), -ReadHelper::signed8($b1));
                continue;
            }
            $control = ReadHelper::readInt8($f);
            if ($control === 0x00) {
                continue;
            }
            if ($control === 0x02) {
                break;
            }
            if ($control === 0xE0) {
                break;
            }
            if ($control === 0x7E) {
                $x = ReadHelper::signed16(ReadHelper::readInt16le($f) ?? 0);
                $y = ReadHelper::signed16(ReadHelper::readInt16le($f) ?? 0);
                $out->move($x, -$y);
                continue;
            }
            if ($control === 0x03) {
                $x = ReadHelper::signed16(ReadHelper::readInt16le($f) ?? 0);
                $y = ReadHelper::signed16(ReadHelper::readInt16le($f) ?? 0);
                $out->move($x, -$y);
                continue;
            }
            if ($control !== null && $control > 0xE0 && $control < 0xF0) {
                $needle = $control - 0xE0;
                $out->needleChange($needle);
                $x = ReadHelper::signed16(ReadHelper::readInt16le($f) ?? 0);
                $y = ReadHelper::signed16(ReadHelper::readInt16le($f) ?? 0);
                $out->move($x, -$y);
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
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        fseek($f, $base + 0x100, SEEK_SET);
        self::readBroStitches($f, $out);
    }
}
