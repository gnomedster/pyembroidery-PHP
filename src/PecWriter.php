<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PecWriter.py.
 */
final class PecWriter
{
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_JUMP;
    public const bool FULL_JUMP = true;
    public const bool ROUND = true;
    public const int MAX_JUMP_DISTANCE = 2047;
    public const int MAX_STITCH_DISTANCE = 2047;

    public const int MASK_07_BIT = 0b01111111;
    public const int JUMP_CODE = 0b00010000;
    public const int TRIM_CODE = 0b00100000;
    public const int FLAG_LONG = 0b10000000;
    public const int PEC_ICON_WIDTH = 48;
    public const int PEC_ICON_HEIGHT = 38;

    public const bool GROUP_LONG = false;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $pattern->fixColorCount();
        $pattern->interpolateStopAsDuplicateColor();
        fwrite($f, "#PEC0001");
        self::writePec($pattern, $f);
    }

    /**
     * @param resource $f
     * @param list<EmbThread>|null $threadlist
     * @return array{0:list<int>, 1:list<int>} [colorIndexList, rgbList]
     */
    public static function writePec(EmbPattern $pattern, $f, ?array $threadlist = null): array
    {
        $extends = $pattern->bounds();
        if ($threadlist === null) {
            $pattern->fixColorCount();
            $threadlist = $pattern->threadlist;
        }
        $colorInfo = self::writePecHeader($pattern, $f, $threadlist);
        self::writePecBlock($pattern, $f, $extends);
        self::writePecGraphics($pattern, $f, $extends);
        return $colorInfo;
    }

    /**
     * @param resource $f
     * @param list<EmbThread> $threadlist
     * @return array{0:list<int>, 1:list<int>}
     */
    public static function writePecHeader(EmbPattern $pattern, $f, array $threadlist): array
    {
        $name = $pattern->getMetadata("name", "Untitled");
        // Label field is 16 BYTES: cap at 8 chars (upstream) and 16 bytes
        // so multi-byte names cannot overflow the fixed-width field.
        $nameStr = is_string($name)
            ? WriteHelper::truncateUtf8Bytes(mb_substr($name, 0, 8), 16)
            : PyStr::format($name);
        WriteHelper::writeStringUtf8($f, sprintf("LA:%-16s\r", $nameStr));
        fwrite($f, "\x20\x20\x20\x20\x20\x20\x20\x20\x20\x20\x20\x20\xFF\x00");
        WriteHelper::writeInt8($f, (int) (self::PEC_ICON_WIDTH / 8)); // PEC BYTE STRIDE
        WriteHelper::writeInt8($f, (int) self::PEC_ICON_HEIGHT); // PEC ICON HEIGHT

        $threadSet = EmbThreadPec::getThreadSet();

        $colorIndexList = EmbThread::buildUniquePalette($threadSet, $pattern->threadlist);

        $rgbList = [];
        foreach ($threadlist as $thread) {
            $rgbList[] = $thread->color;
        }

        $currentThreadCount = count($colorIndexList);
        if ($currentThreadCount !== 0) {
            fwrite($f, "\x20\x20\x20\x20\x20\x20\x20\x20\x20\x20\x20\x20");
            $addValue = $currentThreadCount - 1;
            array_unshift($colorIndexList, $addValue);
            if (!($colorIndexList[0] < 255)) {
                throw new \RuntimeException("too many color changes, (" . count($colorIndexList) . ") out of bounds (0, 255)");
            }
            $bytes = '';
            foreach ($colorIndexList as $v) {
                $bytes .= chr(((int) $v) & 0xFF);
            }
            fwrite($f, $bytes);
        } else {
            fwrite($f, "\x20\x20\x20\x20\x64\x20\x00\x20\x00\x20\x20\x20\xFF");
        }

        for ($i = $currentThreadCount; $i < 463; $i++) {
            fwrite($f, "\x20"); // 520
        }
        return [$colorIndexList, $rgbList];
    }

    /**
     * @param resource $f
     * @param array{0:int|float,1:int|float,2:int|float,3:int|float} $extends
     */
    public static function writePecBlock(EmbPattern $pattern, $f, array $extends): void
    {
        $width = $extends[2] - $extends[0];
        $height = $extends[3] - $extends[1];

        $stitchBlockStartPosition = ftell($f);
        fwrite($f, "\x00\x00");
        WriteHelper::writeInt24le($f, 0); // Space holder.
        fwrite($f, "\x31\xff\xf0");
        // Python int(round(...)) uses banker's rounding.
        WriteHelper::writeInt16le($f, (int) round($width, 0, PHP_ROUND_HALF_EVEN));
        WriteHelper::writeInt16le($f, (int) round($height, 0, PHP_ROUND_HALF_EVEN));
        WriteHelper::writeInt16le($f, 0x1E0);
        WriteHelper::writeInt16le($f, 0x1B0);
        self::pecEncode($pattern, $f);

        $stitchBlockLength = ftell($f) - $stitchBlockStartPosition;

        $currentPosition = ftell($f);
        fseek($f, $stitchBlockStartPosition + 2, SEEK_SET);
        WriteHelper::writeInt24le($f, $stitchBlockLength);
        fseek($f, $currentPosition, SEEK_SET);
    }

    /**
     * @param resource $f
     * @param array{0:int|float,1:int|float,2:int|float,3:int|float} $extends
     */
    public static function writePecGraphics(EmbPattern $pattern, $f, array $extends): void
    {
        $blank = PecGraphics::getBlank();
        foreach ($pattern->getAsStitchblock() as [$stitches]) {
            PecGraphics::drawScaled($extends, $stitches, $blank, 6, 4);
        }
        $bytes = '';
        foreach ($blank as $b) {
            $bytes .= chr($b & 0xFF);
        }
        fwrite($f, $bytes);

        foreach ($pattern->getAsColorblocks() as [$block]) {
            $stitches = [];
            foreach ($block as $s) {
                if (($s->command & EmbConstant::COMMAND_MASK) === EmbConstant::STITCH) {
                    $stitches[] = $s;
                }
            }
            $blank = PecGraphics::getBlank(); // [ 0 ] * 6 * 38
            PecGraphics::drawScaled($extends, $stitches, $blank, 6);
            $out = '';
            foreach ($blank as $b) {
                $out .= chr($b & 0xFF);
            }
            fwrite($f, $out);
        }
    }

    /** @param resource $f */
    public static function writeValue($f, int $value, bool $long = false, int $flag = 0): void
    {
        $data = '';
        if (!$long && $value > -64 && $value < 63) {
            $data .= chr($value & self::MASK_07_BIT);
        } else {
            $value &= 0b0000111111111111;
            $value |= 0b1000000000000000;
            $value |= $flag << 8;
            $data .= chr(($value >> 8) & 0xFF);
            $data .= chr($value & 0xFF);
        }
        fwrite($f, $data);
    }

    /** @param resource $f */
    public static function writeTrimjump($f, int $dx, int $dy): void
    {
        self::writeValue($f, $dx, true, self::TRIM_CODE);
        self::writeValue($f, $dy, true, self::TRIM_CODE);
    }

    /** @param resource $f */
    public static function writeJump($f, int $dx, int $dy): void
    {
        self::writeValue($f, $dx, true, self::JUMP_CODE);
        self::writeValue($f, $dy, true, self::JUMP_CODE);
    }

    /** @param resource $f */
    public static function writeStitch($f, int $dx, int $dy): void
    {
        $long = self::GROUP_LONG && $dx > -64 && $dx < 63 && $dy > -64 && $dy < 63;
        self::writeValue($f, $dx, $long);
        self::writeValue($f, $dy, $long);
    }

    /** @param resource $f */
    public static function pecEncode(EmbPattern $pattern, $f): void
    {
        $colorTwo = true;
        $jumping = true;
        $init = true;
        $sawEnd = false;
        $xx = 0;
        $yy = 0;
        foreach ($pattern->stitches as $stitch) {
            $x = $stitch->x;
            $y = $stitch->y;
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            $dx = (int) round($x - $xx, 0, PHP_ROUND_HALF_EVEN);
            $dy = (int) round($y - $yy, 0, PHP_ROUND_HALF_EVEN);
            // COLOR_CHANGE/STOP/TRIM records carry no displacement;
            // advancing for them would lose a hand-built move before
            // such a command (the encoder never produces those).
            if ($data === EmbConstant::STITCH || $data === EmbConstant::JUMP) {
                $xx += $dx;
                $yy += $dy;
            }
            if ($data === EmbConstant::STITCH) {
                if ($jumping) {
                    if ($dx != 0 && $dy != 0) {
                        self::writeStitch($f, 0, 0);
                    }
                    $jumping = false;
                }
                self::writeStitch($f, $dx, $dy);
            } elseif ($data === EmbConstant::JUMP) {
                $jumping = true;
                if ($init) {
                    self::writeJump($f, $dx, $dy);
                } else {
                    self::writeTrimjump($f, $dx, $dy);
                }
            } elseif ($data === EmbConstant::COLOR_CHANGE) {
                if ($jumping) {
                    self::writeStitch($f, 0, 0);
                    $jumping = false;
                }
                fwrite($f, "\xfe\xb0");
                if ($colorTwo) {
                    fwrite($f, "\x02");
                } else {
                    fwrite($f, "\x01");
                }
                $colorTwo = !$colorTwo;
            } elseif ($data === EmbConstant::STOP) {
                // pass  # These will already be processed into duplicate colors.
            } elseif ($data === EmbConstant::TRIM) {
                // pass
            } elseif ($data === EmbConstant::END) {
                fwrite($f, "\xff");
                $sawEnd = true;
                break;
            }
            $init = false;
        }
        if (!$sawEnd) {
            // No END in a hand-built pattern: emit the FF 00 terminator
            // pair explicitly, otherwise the reader continues into the
            // graphics bytes as phantom stitches.
            fwrite($f, "\xff\x00");
        }
    }
}
