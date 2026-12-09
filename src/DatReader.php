<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Reader for dual Barudan/Sunstar .dat files.
 *
 * Based on upstream pyembroidery/DatReader.py, with one deliberate fix:
 * upstream calls the non-existent `out.needle_out(needle)` for Barudan
 * needle commands 0x09-0x17 (AttributeError in Python, i.e. every
 * Barudan file with needle changes crashes). We emit a proper
 * NEEDLE_SET via needleChange(), like U01Reader does for the identical
 * Barudan encoding.
 */
final class DatReader
{
    /**
     * @param resource $f
     */
    public static function readBarudanDat($f, EmbPattern $out): bool
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $ctrl = ord($bytes[0]);
            $dy = -ord($bytes[1]);
            $dx = ord($bytes[2]);
            if (($ctrl & 0x80) === 0) {
                // This bit should always be set, must be other dat type.
                return false;
            }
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
                // C00 Stop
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
        return true;
    }

    /**
     * @param resource $f
     */
    public static function readSunstarDatStitches($f, EmbPattern $out): void
    {
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $x = ord($bytes[0]) & 0x7F;
            $y = ord($bytes[1]) & 0x7F;
            if (ord($bytes[0]) & 0x80) {
                $x = -$x;
            }
            if (ord($bytes[1]) & 0x80) {
                $y = -$y;
            }
            $y = -$y;
            $ctrl = ord($bytes[2]);
            if ($ctrl === 0x07) {
                $out->stitch($x, $y);
                continue;
            }
            if ($ctrl === 0x04) {
                $out->move($x, $y);
                continue;
            }
            if ($ctrl === 0x80) {
                $out->trim();
                if ($x != 0 || $y != 0) {
                    $out->move($x, $y);
                }
                continue;
            }
            if ($ctrl === 0x87) {
                $out->colorChange();
                if ($x != 0 || $y != 0) {
                    $out->move($x, $y);
                }
                continue;
            }
            if ($ctrl === 0x84) { // Initialized info.
                $out->stitch($x, $y);
                continue;
            } elseif ($ctrl === 0) {
                break;
            }
            break; // Uncaught Control
        }
        $out->end();
    }

    /**
     * @param resource $f
     */
    public static function readSunstarDat($f, EmbPattern $out, int $base = 0): void
    {
        fseek($f, $base + 0x100, SEEK_SET);
        self::readSunstarDatStitches($f, $out);
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        if (!self::readBarudanDat($f, $out)) {
            fseek($f, $base, SEEK_SET);
            self::readSunstarDat($f, $out, $base);
        }
    }
}
