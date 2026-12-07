<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/ShvReader.py.
 */
final class ShvReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $inJump = false;
        fseek($f, 0x56, SEEK_CUR); // header text
        $length = ReadHelper::readInt8($f) ?? 0;
        $out->metadata("name", ReadHelper::readString8($f, $length));

        $designWidth = ReadHelper::readInt8($f) ?? 0;
        $designHeight = ReadHelper::readInt8($f) ?? 0;

        $skip = ceil($designHeight / 2.0) * $designWidth;
        fseek($f, 4 + (int) $skip, SEEK_CUR);
        $colorCount = ReadHelper::readInt8($f) ?? 0;
        fseek($f, 18, SEEK_CUR);
        $threads = EmbThreadShv::getThreadSet();
        /** @var array<int, int> $stitchPerColor */
        $stitchPerColor = [];
        for ($i = 0; $i < $colorCount; $i++) {
            $stitchCount = ReadHelper::readInt32be($f) ?? 0;
            $colorCode = ReadHelper::readInt8($f) ?? 0;
            $thread = $threads[$colorCode % count($threads)];
            $out->addThread($thread);
            $stitchPerColor[$i] = $stitchCount;
            fseek($f, 9, SEEK_CUR);
        }
        fseek($f, -2, SEEK_CUR);

        $stitchesSinceStop = 0;
        $currentColorIndex = 0;
        $maxStitches = $stitchPerColor[$currentColorIndex] ?? 0;
        while (true) {
            $flags = EmbConstant::STITCH;
            if ($inJump) {
                $flags = EmbConstant::JUMP;
            }
            $b0 = ReadHelper::readInt8($f);
            $b1 = ReadHelper::readInt8($f);
            if ($b1 === null) {
                break;
            }
            if ($stitchesSinceStop >= $maxStitches) {
                $out->colorChange();
                $stitchesSinceStop = 0;
                $currentColorIndex++;
                $maxStitches = $stitchPerColor[$currentColorIndex] ?? 0xFFFFFFFF;
            }
            if ($b0 === 0x80) {
                $stitchesSinceStop++;
                if ($b1 === 3) {
                    continue;
                } elseif ($b1 === 2) {
                    $inJump = false;
                    continue;
                } elseif ($b1 === 1) {
                    $stitchesSinceStop += 2;
                    $sx = ReadHelper::signed16(ReadHelper::readInt16be($f) ?? 0);
                    $sy = ReadHelper::signed16(ReadHelper::readInt16be($f) ?? 0);
                    $inJump = true;
                    $out->move($sx, $sy);
                    continue;
                }
            }
            $dx = ReadHelper::signed8($b0 ?? 0);
            $dy = ReadHelper::signed8($b1);
            $stitchesSinceStop++;
            $out->addStitchRelative($flags, $dx, $dy);
        }
        $out->end();
    }
}
