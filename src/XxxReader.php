<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/XxxReader.py.
 * 7F 08 00 00 is color change.
 * 7F 01 xx yy is unstitched.
 * 7F 7F 02 14 is end.
 */
final class XxxReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        fseek($f, 0x27, SEEK_CUR);
        $numOfColors = ReadHelper::readInt16le($f) ?? 0;
        fseek($f, $base + 0x100, SEEK_SET);
        while (true) {
            $b1 = ReadHelper::readInt8($f);
            if ($b1 === null) {
                break;
            }
            if ($b1 === 0x7D || $b1 === 0x7E) { // not seen a 7E big jump code
                $x = ReadHelper::readInt16le($f) ?? 0;
                $y = ReadHelper::readInt16le($f) ?? 0;
                $out->move(ReadHelper::signed16($x), -ReadHelper::signed16($y));
                continue;
            }
            $b2 = ReadHelper::readInt8($f);
            if ($b2 === null) {
                break;
            }
            if ($b1 !== 0x7F) {
                $out->stitch(ReadHelper::signed8($b1), -ReadHelper::signed8($b2));
                continue;
            }
            $b3 = ReadHelper::readInt8($f) ?? 0;
            $b4 = ReadHelper::readInt8($f) ?? 0;
            if ($b2 === 0x01) {
                $out->move(ReadHelper::signed8($b3), -ReadHelper::signed8($b4));
                continue;
            } elseif ($b2 === 0x03) {
                $out->trim();
                $x = ReadHelper::signed8($b3);
                $y = -ReadHelper::signed8($b4);
                if ($x != 0 || $y != 0) {
                    $out->move($x, $y);
                }
                continue;
            } elseif ($b2 === 0x08 || ($b2 >= 0x0A && $b2 <= 0x17)) {
                $out->colorChange();
                continue;
            } elseif ($b2 === 0x7F) {
                break; // End
            } elseif ($b2 === 0x18) {
                break; // End
            }
            // Uncaught control code: stop. (Upstream falls through and
            // re-reads the next bytes as a fresh record, desyncing the
            // stream; every other reader breaks on uncaught controls.)
            break;
        }
        $out->end();
        fseek($f, 2, SEEK_CUR);
        for ($i = 0; $i < $numOfColors; $i++) {
            $colorValue = ReadHelper::readInt32be($f);
            if ($colorValue === null) {
                break;
            }
            $thread = new EmbThread();
            $thread->color = $colorValue;
            $out->addThread($thread);
        }
    }
}
