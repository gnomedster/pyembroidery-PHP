<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/SewReader.py.
 */
final class SewReader
{
    /**
     * @param resource $f
     */
    public static function readSewStitches($f, EmbPattern $out): void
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
            $control = $b1;
            $bytes2 = ReadHelper::readBytes($f, 2);
            if (strlen($bytes2) !== 2) {
                break;
            }
            $c0 = ord($bytes2[0]);
            $c1 = ord($bytes2[1]);
            if (($control & 1) !== 0) {
                $out->colorChange();
                continue;
            }
            if ($control === 0x04 || $control === 0x02) {
                $out->move(ReadHelper::signed8($c0), -ReadHelper::signed8($c1));
                continue;
            }
            if ($control === 0x10) {
                $out->stitch(ReadHelper::signed8($c0), -ReadHelper::signed8($c1));
                continue;
            }
            break;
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
        $threads = EmbThreadSew::getThreadSet();
        $colors = ReadHelper::readInt16le($f) ?? 0;
        for ($c = 0; $c < $colors; $c++) {
            $index = (ReadHelper::readInt16le($f) ?? 0) % count($threads);
            $out->addThread($threads[$index]);
        }

        fseek($f, $base + 0x1D78, SEEK_SET);
        self::readSewStitches($f, $out);
    }
}
