<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/U01Reader.py.
 */
final class U01Reader
{
    /**
     * @param resource $f
     */
    public static function readU01Stitches($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $ctrl = ord($bytes[0]);
            $dy = -ord($bytes[1]);
            $dx = ord($bytes[2]);
            if (($ctrl & 0x20) !== 0) {
                $dx = -$dx;
            }
            if (($ctrl & 0x40) !== 0) {
                $dy = -$dy;
            }
            $command = $ctrl & 0b11111;
            if ($command === 0x0) {
                // Stitch
                $out->stitch($dx, $dy);
                continue;
            }
            if ($command === 0x01) {
                // Jump
                $out->move($dx, $dy);
                continue;
            }
            if ($command === 0x02) {
                // Fast
                $out->addStitchRelative(EmbConstant::FAST);
                if ($dx != 0 || $dy != 0) {
                    $out->stitch($dx, $dy);
                }
                continue;
            }
            if ($command === 0x03) {
                // Fast, Jump
                $out->addStitchRelative(EmbConstant::FAST);
                if ($dx != 0 || $dy != 0) {
                    $out->move($dx, $dy);
                }
                continue;
            }
            if ($command === 0x04) {
                // Slow
                $out->addStitchRelative(EmbConstant::SLOW);
                if ($dx != 0 || $dy != 0) {
                    $out->stitch($dx, $dy);
                }
                continue;
            }
            if ($command === 0x05) {
                // Slow, Jump
                $out->addStitchRelative(EmbConstant::SLOW);
                if ($dx != 0 || $dy != 0) {
                    $out->move($dx, $dy);
                }
                continue;
            }
            if ($command === 0x06) {
                // T1 Top Thread Trimming, TTrim.
                $out->trim();
                if ($dx != 0 || $dy != 0) {
                    $out->move($dx, $dy);
                }
                continue;
            }
            if ($command === 0x07) {
                // T2 Bobbin Threading
                $out->trim();
                if ($dx != 0 || $dy != 0) {
                    $out->move($dx, $dy);
                }
                continue;
            }
            if ($command === 0x08) {
                // C00 Stop (A8 rather than E8 in some files)
                $out->stop();
                if ($dx != 0 || $dy != 0) {
                    $out->move($dx, $dy);
                }
                continue;
            }
            if ($command >= 0x09 && $command <= 0x17) {
                // C01 - C14
                $needle = $command - 0x08;
                $out->needleChange($needle);
                if ($dx != 0 || $dy != 0) {
                    $out->move($dx, $dy);
                }
                continue;
            }
            if ($command === 0x18) {
                break;
            }
            if ($ctrl === 0x2B) {
                break; // Rare postfix data from machine. Do not read this.
            }
            break; // Uncaught Command
        }
        $out->end();
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        fseek($f, 0x80, SEEK_CUR);
        fseek($f, 0x80, SEEK_CUR);
        self::readU01Stitches($f, $out);
    }
}
