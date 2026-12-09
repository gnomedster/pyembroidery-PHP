<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PecReader.py.
 */
final class PecReader
{
    public const int JUMP_CODE = 0x10;
    public const int TRIM_CODE = 0x20;
    public const int FLAG_LONG = 0x80;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $pecString = ReadHelper::readString8($f, 8);
        // pec_string must equal #PEC0001
        self::readPec($f, $out);
        $out->interpolateDuplicateColorAsStop();
    }

    /**
     * @param resource $f
     * @param list<EmbThread>|null $pesChart PES-loaded thread chart (by reference; consumed in tabled mode)
     */
    public static function readPec($f, EmbPattern $out, ?array &$pesChart = null): void
    {
        fseek($f, 3, SEEK_CUR); // LA:
        $label = ReadHelper::readString8($f, 16); // Label
        if ($label !== null) {
            // Lowercase "name" (canonical everywhere else, e.g. DST/PES
            // writers). Upstream uses "Name" here, which silently loses
            // the design name on PEC -> PES/DST conversion.
            $out->metadata("name", trim($label));
        }
        fseek($f, 0xF, SEEK_CUR); // Dunno, spaces then 0xFF 0x00
        $pecGraphicByteStride = ReadHelper::readInt8($f) ?? 6;
        $pecGraphicIconHeight = ReadHelper::readInt8($f) ?? 38;
        fseek($f, 0xC, SEEK_CUR);
        $colorChanges = ReadHelper::readInt8($f) ?? 0;
        // PEC stores (colour count - 1); 0xFF is the writer's
        // "no colours" sentinel (see PecWriter empty branch).
        $countColors = $colorChanges === 0xFF ? 0 : $colorChanges + 1;
        $colorBytes = ReadHelper::readBytes($f, $countColors);
        /** @var list<int> $colorByteInts */
        $colorByteInts = [];
        for ($i = 0; $i < strlen($colorBytes); $i++) {
            $colorByteInts[] = ord($colorBytes[$i]);
        }
        $threads = [];
        self::mapPecColors($colorByteInts, $out, $pesChart, $threads);
        // Land on the stitch-block length field; total advance from the
        // count byte is constant regardless of colour count.
        fseek($f, 0x1D1 - $countColors, SEEK_CUR);
        $stitchBlockEnd = (ReadHelper::readInt24le($f) ?? 0) - 5 + ftell($f);
        // The end of this value is already 5 into the stitchblock.

        // 3 bytes, '\x31\xff\xf0', 4 2-byte shorts. 11 total.
        fseek($f, 0x0B, SEEK_CUR);
        self::readPecStitches($f, $out);
        fseek($f, $stitchBlockEnd, SEEK_SET);

        $byteSize = $pecGraphicByteStride * $pecGraphicIconHeight;

        self::readPecGraphics(
            $f,
            $out,
            $byteSize,
            $pecGraphicByteStride,
            $countColors + 1,
            $threads
        );
    }

    /**
     * @param resource $f
     * @param list<EmbThread|null> $values
     */
    public static function readPecGraphics($f, EmbPattern $out, int $size, int $stride, int $count, array $values): void
    {
        $v = $values;
        array_unshift($v, null);
        for ($i = 0; $i < $count; $i++) {
            $graphicBytes = ReadHelper::readBytes($f, $size);
            $graphic = [];
            for ($k = 0; $k < strlen($graphicBytes); $k++) {
                $graphic[] = ord($graphicBytes[$k]);
            }
            $name = "pec_graphic_" . $i;
            $out->metadata($name, [$graphic, $stride, $v[$i] ?? null]);
        }
    }

    /**
     * @param list<int> $colorbytes
     * @param list<EmbThread|null> $values
     */
    public static function processPecColors(array $colorbytes, EmbPattern $out, array &$values): void
    {
        $threadSet = EmbThreadPec::getThreadSet();
        $maxValue = count($threadSet);
        foreach ($colorbytes as $byte) {
            $threadValue = $threadSet[$byte % $maxValue];
            $out->addThread($threadValue);
            $values[] = $threadValue;
        }
    }

    /**
     * @param list<int> $colorbytes
     * @param list<EmbThread> $chart consumed (array_shift) as upstream pop(0)
     * @param list<EmbThread|null> $values
     */
    public static function processPecTable(array $colorbytes, EmbPattern $out, array &$chart, array &$values): void
    {
        // This is how PEC actually allocates pre-defined threads to blocks.
        $threadSet = EmbThreadPec::getThreadSet();
        $maxValue = count($threadSet);
        $threadMap = [];
        foreach ($colorbytes as $i => $byte) {
            $colorIndex = $byte % $maxValue;
            $threadValue = $threadMap[$colorIndex] ?? null;
            if ($threadValue === null) {
                if (count($chart) > 0) {
                    $threadValue = array_shift($chart);
                } else {
                    $threadValue = $threadSet[$colorIndex];
                }
                $threadMap[$colorIndex] = $threadValue;
            }
            $out->addThread($threadValue);
            $values[] = $threadValue;
        }
    }

    /**
     * @param list<int> $colorbytes
     * @param list<EmbThread>|null $chart
     * @param list<EmbThread|null> $values
     */
    public static function mapPecColors(array $colorbytes, EmbPattern $out, ?array &$chart, array &$values): void
    {
        if ($chart === null || count($chart) === 0) {
            // Reading pec colors.
            self::processPecColors($colorbytes, $out, $values);
        } elseif (count($chart) >= count($colorbytes)) {
            // Reading threads in 1 : 1 mode.
            foreach ($chart as $thread) {
                $out->addThread($thread);
                $values[] = $thread;
            }
        } else {
            // Reading tabled mode threads.
            self::processPecTable($colorbytes, $out, $chart, $values);
        }
    }

    public static function signed12(int $b): int
    {
        $b &= 0xFFF;
        if ($b > 0x7FF) {
            return -0x1000 + $b;
        }
        return $b;
    }

    public static function signed7(int $b): int
    {
        if ($b > 63) {
            return -128 + $b;
        }
        return $b;
    }

    /**
     * @param resource $f
     */
    public static function readPecStitches($f, EmbPattern $out): void
    {
        while (true) {
            $val1 = ReadHelper::readInt8($f);
            $val2 = ReadHelper::readInt8($f);
            if (($val1 === 0xFF && $val2 === 0x00) || $val2 === null) {
                break;
            }
            if ($val1 === 0xFE && $val2 === 0xB0) {
                fseek($f, 1, SEEK_CUR);
                $out->colorChange(0, 0);
                continue;
            }
            $jump = false;
            $trim = false;
            if (($val1 & self::FLAG_LONG) !== 0) {
                if (($val1 & self::TRIM_CODE) !== 0) {
                    $trim = true;
                }
                if (($val1 & self::JUMP_CODE) !== 0) {
                    $jump = true;
                }
                $code = ($val1 << 8) | $val2;
                $x = self::signed12($code);
                $val2 = ReadHelper::readInt8($f);
                if ($val2 === null) {
                    break;
                }
            } else {
                $x = self::signed7($val1);
            }

            if (($val2 & self::FLAG_LONG) !== 0) {
                if (($val2 & self::TRIM_CODE) !== 0) {
                    $trim = true;
                }
                if (($val2 & self::JUMP_CODE) !== 0) {
                    $jump = true;
                }
                $val3 = ReadHelper::readInt8($f);
                if ($val3 === null) {
                    break;
                }
                $code = ($val2 << 8) | $val3;
                $y = self::signed12($code);
            } else {
                $y = self::signed7($val2);
            }
            if ($jump) {
                $out->move($x, $y);
            } elseif ($trim) {
                $out->trim();
                $out->move($x, $y);
            } else {
                $out->stitch($x, $y);
            }
        }
        $out->end();
    }
}
