<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/HusReader.py.
 */
final class HusReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        $magicCode = ReadHelper::readInt32le($f);
        $numberOfStitches = ReadHelper::readInt32le($f) ?? 0;
        $numberOfColors = ReadHelper::readInt32le($f) ?? 0;

        $extendPosX = ReadHelper::signed16(ReadHelper::readInt16le($f) ?? 0);
        $extendPosY = ReadHelper::signed16(ReadHelper::readInt16le($f) ?? 0);
        $extendNegX = ReadHelper::signed16(ReadHelper::readInt16le($f) ?? 0);
        $extendNegY = ReadHelper::signed16(ReadHelper::readInt16le($f) ?? 0);

        $commandOffset = ReadHelper::readInt32le($f) ?? 0;
        $xOffset = ReadHelper::readInt32le($f) ?? 0;
        $yOffset = ReadHelper::readInt32le($f) ?? 0;

        $stringValue = ReadHelper::readString8($f, 8);

        $unknown16Bit = ReadHelper::readInt16le($f);

        $husThreadSet = EmbThreadHus::getThreadSet();
        for ($i = 0; $i < $numberOfColors; $i++) {
            $index = ReadHelper::readInt16le($f);
            if ($index === null) {
                break; // truncated colour table: stop (see JefReader)
            }
            // Modulo like the SEW/JEF readers: a corrupt/out-of-range
            // chart index wraps instead of crashing (upstream raises
            // IndexError here).
            $out->addThread($husThreadSet[$index % count($husThreadSet)]);
        }
        fseek($f, $base + $commandOffset, SEEK_SET);
        $commandCompressed = ReadHelper::readBytes($f, $xOffset - $commandOffset);
        fseek($f, $base + $xOffset, SEEK_SET);
        $xCompressed = ReadHelper::readBytes($f, $yOffset - $xOffset);
        fseek($f, $base + $yOffset, SEEK_SET);
        $yCompressed = ReadHelper::readBytes($f, PHP_INT_MAX);

        $commandDecompressed = EmbCompress::expand($commandCompressed, $numberOfStitches);
        $xDecompressed = EmbCompress::expand($xCompressed, $numberOfStitches);
        $yDecompressed = EmbCompress::expand($yCompressed, $numberOfStitches);

        $stitchCount = min(strlen($commandDecompressed), strlen($xDecompressed), strlen($yDecompressed));

        for ($i = 0; $i < $stitchCount; $i++) {
            $cmd = ord($commandDecompressed[$i]);
            $x = ReadHelper::signed8(ord($xDecompressed[$i]));
            $y = -ReadHelper::signed8(ord($yDecompressed[$i]));
            if ($cmd === 0x80) { // STITCH
                $out->stitch($x, $y);
            } elseif ($cmd === 0x81) { // JUMP
                $out->move($x, $y);
            } elseif ($cmd === 0x84) { // COLOR_CHANGE
                $out->colorChange($x, $y);
            } elseif ($cmd === 0x88) { // TRIM
                if ($x != 0 || $y != 0) {
                    $out->move($x, $y);
                }
                $out->trim();
            } elseif ($cmd === 0x90) { // END
                break;
            } else { // UNMAPPED COMMAND
                break;
            }
        }
        $out->end();
    }
}
