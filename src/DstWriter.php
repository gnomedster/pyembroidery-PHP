<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/DstWriter.py.
 */
final class DstWriter
{
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_UTILIZE;
    public const bool WRITES_SPEEDS = false;
    public const bool FULL_JUMP = false;
    public const bool ROUND = true;
    public const int MAX_JUMP_DISTANCE = 121;
    public const int MAX_STITCH_DISTANCE = 121;

    public const int PPMM = 10;
    public const int DSTHEADERSIZE = 512;

    private static function bit(int $b): int
    {
        return 1 << $b;
    }

    public static function encodeRecord(float|int $x, float|int $y, int $flags): string
    {
        $y = -$y; // flips the coordinate y space.
        $b0 = 0;
        $b1 = 0;
        $b2 = 0;
        if ($flags === EmbConstant::JUMP || $flags === EmbConstant::SEQUIN_EJECT) {
            $b2 += self::bit(7); // jumpstitch 10xxxx11
        }
        if ($flags === EmbConstant::STITCH || $flags === EmbConstant::JUMP || $flags === EmbConstant::SEQUIN_EJECT) {
            $b2 += self::bit(0);
            $b2 += self::bit(1);
            if ($x > 40) {
                $b2 += self::bit(2);
                $x -= 81;
            }
            if ($x < -40) {
                $b2 += self::bit(3);
                $x += 81;
            }
            if ($x > 13) {
                $b1 += self::bit(2);
                $x -= 27;
            }
            if ($x < -13) {
                $b1 += self::bit(3);
                $x += 27;
            }
            if ($x > 4) {
                $b0 += self::bit(2);
                $x -= 9;
            }
            if ($x < -4) {
                $b0 += self::bit(3);
                $x += 9;
            }
            if ($x > 1) {
                $b1 += self::bit(0);
                $x -= 3;
            }
            if ($x < -1) {
                $b1 += self::bit(1);
                $x += 3;
            }
            if ($x > 0) {
                $b0 += self::bit(0);
                $x -= 1;
            }
            if ($x < 0) {
                $b0 += self::bit(1);
                $x += 1;
            }
            if ($x != 0) {
                throw new \InvalidArgumentException("The dx value given to the writer exceeds maximum allowed.");
            }
            if ($y > 40) {
                $b2 += self::bit(5);
                $y -= 81;
            }
            if ($y < -40) {
                $b2 += self::bit(4);
                $y += 81;
            }
            if ($y > 13) {
                $b1 += self::bit(5);
                $y -= 27;
            }
            if ($y < -13) {
                $b1 += self::bit(4);
                $y += 27;
            }
            if ($y > 4) {
                $b0 += self::bit(5);
                $y -= 9;
            }
            if ($y < -4) {
                $b0 += self::bit(4);
                $y += 9;
            }
            if ($y > 1) {
                $b1 += self::bit(7);
                $y -= 3;
            }
            if ($y < -1) {
                $b1 += self::bit(6);
                $y += 3;
            }
            if ($y > 0) {
                $b0 += self::bit(7);
                $y -= 1;
            }
            if ($y < 0) {
                $b0 += self::bit(6);
                $y += 1;
            }
            if ($y != 0) {
                throw new \InvalidArgumentException("The dy value given to the writer exceeds maximum allowed.");
            }
        } elseif ($flags === EmbConstant::COLOR_CHANGE) {
            $b2 = 0b11000011;
        } elseif ($flags === EmbConstant::STOP) {
            $b2 = 0b11000011;
        } elseif ($flags === EmbConstant::END) {
            $b2 = 0b11110011;
        } elseif ($flags === EmbConstant::SEQUIN_MODE) {
            $b2 = 0b01000011;
        }
        return chr($b0 & 0xFF) . chr($b1 & 0xFF) . chr($b2 & 0xFF);
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $extendedHeader = false;
        $trimAt = 3;
        if ($settings !== null) {
            $extendedHeader = $settings["extended header"] ?? $extendedHeader; // deprecated, use version="extended"
            $version = $settings["version"] ?? "default";
            if ($version === "extended") {
                $extendedHeader = true;
            }
            $trimAt = $settings["trim_at"] ?? $trimAt;
        }
        $bounds = $pattern->bounds();

        // Header is a fixed 512-byte block starting at the current
        // stream position (which may be non-zero for embedded files).
        $headerStart = ftell($f);
        $headerStart = $headerStart === false ? 0 : $headerStart;
        $headerEnd = $headerStart + self::DSTHEADERSIZE;

        $name = $pattern->getMetadata("name", "Untitled");
        // LA label field is 16 bytes; truncating prevents the header
        // from overflowing its 512-byte block and corrupting the file.
        $nameStr = WriteHelper::truncateUtf8Bytes(PyStr::format($name), 16);

        WriteHelper::writeStringUtf8($f, sprintf("LA:%-16s\r", $nameStr));
        WriteHelper::writeStringUtf8($f, sprintf("ST:%7d\r", $pattern->countStitches()));
        WriteHelper::writeStringUtf8($f, sprintf("CO:%3d\r", $pattern->countColorChanges()));

        WriteHelper::writeStringUtf8($f, sprintf("+X:%5d\r", abs($bounds[2])));
        WriteHelper::writeStringUtf8($f, sprintf("-X:%5d\r", abs($bounds[0])));
        WriteHelper::writeStringUtf8($f, sprintf("+Y:%5d\r", abs($bounds[3])));
        WriteHelper::writeStringUtf8($f, sprintf("-Y:%5d\r", abs($bounds[1])));
        $ax = 0;
        $ay = 0;
        if (count($pattern->stitches) > 0) {
            $last = count($pattern->stitches) - 1;
            $ax = (int) $pattern->stitches[$last]->x;
            $ay = -(int) $pattern->stitches[$last]->y;
        }
        if ($ax >= 0) {
            WriteHelper::writeStringUtf8($f, sprintf("AX:+%5d\r", $ax));
        } else {
            WriteHelper::writeStringUtf8($f, sprintf("AX:-%5d\r", abs($ax)));
        }
        if ($ay >= 0) {
            WriteHelper::writeStringUtf8($f, sprintf("AY:+%5d\r", $ay));
        } else {
            WriteHelper::writeStringUtf8($f, sprintf("AY:-%5d\r", abs($ay)));
        }
        WriteHelper::writeStringUtf8($f, sprintf("MX:+%5d\r", 0));
        WriteHelper::writeStringUtf8($f, sprintf("MY:+%5d\r", 0));
        WriteHelper::writeStringUtf8($f, sprintf("PD:%6s\r", "******"));
        if ($extendedHeader) {
            // Extended lines share the fixed 512-byte header block
            // (last byte reserved for \x1a); skip lines that don't fit.
            $writeExtendedLine = function (string $line) use ($f, $headerEnd): bool {
                $tell = ftell($f);
                if ($tell !== false && $tell + strlen($line) > $headerEnd - 1) {
                    return false;
                }
                WriteHelper::writeStringUtf8($f, $line);
                return true;
            };
            $author = $pattern->getMetadata("author");
            if ($author !== null) {
                $writeExtendedLine(sprintf("AU:%s\r", PyStr::format($author)));
            }
            $metaCopyright = $pattern->getMetadata("copyright");
            if ($metaCopyright !== null) {
                $writeExtendedLine(sprintf("CP:%s\r", PyStr::format($metaCopyright)));
            }
            if (count($pattern->threadlist) > 0) {
                foreach ($pattern->threadlist as $thread) {
                    $line = sprintf(
                        "TC:%s,%s,%s\r",
                        $thread->hexColor(),
                        PyStr::format($thread->description),
                        PyStr::format($thread->catalogNumber)
                    );
                    if (!$writeExtendedLine($line)) {
                        break;
                    }
                }
            }
        }
        fwrite($f, "\x1a");
        $tell = ftell($f);
        if ($tell !== false) {
            for ($i = $tell; $i < $headerEnd; $i++) {
                fwrite($f, "\x20"); // space
            }
        }

        $xx = 0;
        $yy = 0;
        foreach ($pattern->stitches as $stitch) {
            $x = $stitch->x;
            $y = $stitch->y;
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            // Python int(round(...)) uses banker's rounding.
            $dx = (int) round($x - $xx, 0, PHP_ROUND_HALF_EVEN);
            $dy = (int) round($y - $yy, 0, PHP_ROUND_HALF_EVEN);

            // Only displacement-carrying records advance the tracked
            // needle position. TRIM/COLOR_CHANGE/STOP/SEQUIN_MODE/END
            // records carry no delta in DST; advancing for them (as
            // upstream does) shifts every following stitch when a
            // hand-built pattern moves before such a command. Unknown
            // commands (SLOW/FAST) are skipped, not zero-encoded.
            $displacing = $data === EmbConstant::STITCH
                || $data === EmbConstant::JUMP
                || $data === EmbConstant::SEQUIN_EJECT;
            if ($displacing) {
                $xx += $dx;
                $yy += $dy;
            }
            if ($data === EmbConstant::TRIM) {
                $delta = -4;
                fwrite($f, self::encodeRecord(-$delta / 2, -$delta / 2, EmbConstant::JUMP));
                for ($p = 1; $p < $trimAt - 1; $p++) {
                    fwrite($f, self::encodeRecord($delta, $delta, EmbConstant::JUMP));
                    $delta = -$delta;
                }
                fwrite($f, self::encodeRecord($delta / 2, $delta / 2, EmbConstant::JUMP));
            } elseif ($displacing) {
                fwrite($f, self::encodeRecord($dx, $dy, $data));
            } elseif (
                $data === EmbConstant::COLOR_CHANGE
                || $data === EmbConstant::STOP
                || $data === EmbConstant::SEQUIN_MODE
                || $data === EmbConstant::END
            ) {
                fwrite($f, self::encodeRecord(0, 0, $data));
            }
            // else: SLOW/FAST/unknown - no record
        }
    }
}
