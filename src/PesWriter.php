<?php

declare(strict_types=1);

namespace PyEmbroidery;

use Generator;

/**
 * Port of pyembroidery/PesWriter.py.
 */
final class PesWriter
{
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_JUMP;
    public const bool FULL_JUMP = true;
    public const bool ROUND = true;
    public const int MAX_JUMP_DISTANCE = 2047;
    public const int MAX_STITCH_DISTANCE = 2047;

    public const float VERSION_1 = 1.0;
    public const float VERSION_6 = 6.0;

    public const string PES_VERSION_1_SIGNATURE = "#PES0001";
    public const string PES_VERSION_6_SIGNATURE = "#PES0060";

    public const string EMB_ONE = "CEmbOne";
    public const string EMB_SEG = "CSewSeg";

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $pattern->fixColorCount();
        $pattern->interpolateStopAsDuplicateColor();
        $version = self::VERSION_1;
        $truncated = false;
        if ($settings !== null) {
            $version = $settings["pes version"] ?? self::VERSION_1; // deprecated, use "version".
            $version = $settings["version"] ?? $version;
            $truncated = (bool) ($settings["truncated"] ?? false);
            if (is_string($version)) {
                if (str_ends_with($version, "t")) {
                    $truncated = true;
                    $version = substr($version, 0, -1);
                }
                if (!is_numeric($version)) {
                    throw new \InvalidArgumentException("Unsupported PES version '{$version}'. Use 1, 6, 1t or 6t");
                }
            }
            if (!is_int($version) && !is_float($version) && !is_string($version)) {
                throw new \InvalidArgumentException("Unsupported PES version type " . get_debug_type($version));
            }
            $version = (float) $version;
        }
        if ($version != self::VERSION_1 && $version != self::VERSION_6) {
            // Upstream silently writes a 0-byte file for versions other
            // than 1/6; fail loudly instead.
            throw new \InvalidArgumentException("Unsupported PES version {$version}. Use 1, 6, 1t or 6t");
        }
        if ($truncated) {
            if ($version == self::VERSION_1) {
                self::writeTruncatedVersion1($pattern, $f);
            } elseif ($version == self::VERSION_6) {
                self::writeTruncatedVersion6($pattern, $f);
            }
        } else {
            if ($version == self::VERSION_1) {
                self::writeVersion1($pattern, $f);
            } elseif ($version == self::VERSION_6) {
                self::writeVersion6($pattern, $f);
            }
        }
    }

    /** @param resource $f */
    public static function writeTruncatedVersion1(EmbPattern $pattern, $f): void
    {
        WriteHelper::writeStringUtf8($f, self::PES_VERSION_1_SIGNATURE);
        fwrite($f, "\x16\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00");
        PecWriter::writePec($pattern, $f);
    }

    /** @param resource $f */
    public static function writeTruncatedVersion6(EmbPattern $pattern, $f): void
    {
        $chart = $pattern->threadlist;
        WriteHelper::writeStringUtf8($f, self::PES_VERSION_6_SIGNATURE);
        $placeholderPecBlock = ftell($f);
        WriteHelper::writeInt32le($f, 0); // Placeholder for PEC BLOCK
        self::writePesHeaderV6($pattern, $f, $chart, 0);
        fwrite($f, str_repeat("\x00", 5));
        WriteHelper::writeInt16le($f, 0x0000);
        WriteHelper::writeInt16le($f, 0x0000);
        $currentPosition = ftell($f);
        fseek($f, $placeholderPecBlock, SEEK_SET);
        WriteHelper::writeInt32le($f, $currentPosition);
        fseek($f, $currentPosition, SEEK_SET);
        PecWriter::writePec($pattern, $f);
        self::writePesAddendum($f, [[0xFF], []]);
        WriteHelper::writeInt16le($f, 0x0000); // Found in version 6 not 5,4
    }

    /** @param resource $f */
    public static function writeVersion1(EmbPattern $pattern, $f): void
    {
        $chart = EmbThreadPec::getThreadSet();
        WriteHelper::writeStringUtf8($f, self::PES_VERSION_1_SIGNATURE);

        $extends = $pattern->bounds();
        $cx = ($extends[2] + $extends[0]) / 2.0;
        $cy = ($extends[3] + $extends[1]) / 2.0;

        $left = $extends[0] - $cx;
        $top = $extends[1] - $cy;
        $right = $extends[2] - $cx;
        $bottom = $extends[3] - $cy;

        $placeholderPecBlock = ftell($f);
        WriteHelper::writeInt32le($f, 0); // Placeholder for PEC BLOCK

        if (count($pattern->stitches) === 0) {
            self::writePesHeaderV1($f, 0);
            WriteHelper::writeInt16le($f, 0x0000);
            WriteHelper::writeInt16le($f, 0x0000);
        } else {
            self::writePesHeaderV1($f, 1);
            WriteHelper::writeInt16le($f, 0xFFFF);
            WriteHelper::writeInt16le($f, 0x0000);
            self::writePesBlocks($f, $pattern, $chart, $left, $top, $right, $bottom, $cx, $cy);
        }

        $currentPosition = ftell($f);
        fseek($f, $placeholderPecBlock, SEEK_SET);
        WriteHelper::writeInt32le($f, $currentPosition);
        fseek($f, $currentPosition, SEEK_SET);

        PecWriter::writePec($pattern, $f);
    }

    /** @param resource $f */
    public static function writeVersion6(EmbPattern $pattern, $f): void
    {
        $pattern->fixColorCount();
        $chart = $pattern->threadlist;
        WriteHelper::writeStringUtf8($f, self::PES_VERSION_6_SIGNATURE);

        $extends = $pattern->bounds();
        $cx = ($extends[2] + $extends[0]) / 2.0;
        $cy = ($extends[3] + $extends[1]) / 2.0;

        $left = $extends[0] - $cx;
        $top = $extends[1] - $cy;
        $right = $extends[2] - $cx;
        $bottom = $extends[3] - $cy;

        $placeholderPecBlock = ftell($f);
        WriteHelper::writeInt32le($f, 0); // Placeholder for PEC BLOCK

        if (count($pattern->stitches) === 0) {
            self::writePesHeaderV6($pattern, $f, $chart, 0);
            WriteHelper::writeInt16le($f, 0x0000);
            WriteHelper::writeInt16le($f, 0x0000);
        } else {
            self::writePesHeaderV6($pattern, $f, $chart, 1);
            WriteHelper::writeInt16le($f, 0xFFFF);
            WriteHelper::writeInt16le($f, 0x0000);
            $log = self::writePesBlocks($f, $pattern, $chart, $left, $top, $right, $bottom, $cx, $cy);
            // In version 6 there is some node, tree, order thing.
            WriteHelper::writeInt32le($f, 0);
            WriteHelper::writeInt32le($f, 0);
            for ($i = 0; $i < count($log); $i++) {
                WriteHelper::writeInt32le($f, $i);
                WriteHelper::writeInt32le($f, 0);
            }
        }

        $currentPosition = ftell($f);
        fseek($f, $placeholderPecBlock, SEEK_SET);
        WriteHelper::writeInt32le($f, $currentPosition);
        fseek($f, $currentPosition, SEEK_SET);
        $colorInfo = PecWriter::writePec($pattern, $f);
        self::writePesAddendum($f, $colorInfo);
        WriteHelper::writeInt16le($f, 0x0000); // Found in version 6 not 5,4
    }

    /** @param resource $f */
    public static function writePesHeaderV1($f, int $distinctBlockObjects): void
    {
        WriteHelper::writeInt16le($f, 0x01); // scale to fit
        WriteHelper::writeInt16le($f, 0x01); // 0 = 100x100, 130x180 hoop
        WriteHelper::writeInt16le($f, $distinctBlockObjects);
    }

    /**
     * @param resource $f
     * @param list<EmbThread|null> $chart
     */
    public static function writePesHeaderV6(EmbPattern $pattern, $f, array $chart, int $distinctBlockObjects): void
    {
        WriteHelper::writeInt16le($f, 0x01); // 0 = 100x100, 130x180 hoop
        fwrite($f, "02"); // This is an 2-digit ascii number.
        self::writePesString8($f, $pattern->getMetadata("name"));
        self::writePesString8($f, $pattern->getMetadata("category"));
        self::writePesString8($f, $pattern->getMetadata("author"));
        self::writePesString8($f, $pattern->getMetadata("keywords"));
        self::writePesString8($f, $pattern->getMetadata("comments"));
        WriteHelper::writeInt16le($f, 0); // OptimizeHoopChange = False
        WriteHelper::writeInt16le($f, 0); // Design Page Is Custom = False
        WriteHelper::writeInt16le($f, 0x64); // Hoop Width
        WriteHelper::writeInt16le($f, 0x64); // Hoop Height
        WriteHelper::writeInt16le($f, 0); // Use Existing Design Area = False
        WriteHelper::writeInt16le($f, 0xC8); // designWidth
        WriteHelper::writeInt16le($f, 0xC8); // designHeight
        WriteHelper::writeInt16le($f, 0x64); // designPageSectionWidth
        WriteHelper::writeInt16le($f, 0x64); // designPageSectionHeight
        WriteHelper::writeInt16le($f, 0x64); // p6 # 100
        WriteHelper::writeInt16le($f, 0x07); // designPageBackgroundColor
        WriteHelper::writeInt16le($f, 0x13); // designPageForegroundColor
        WriteHelper::writeInt16le($f, 0x01); // ShowGrid
        WriteHelper::writeInt16le($f, 0x01); // WithAxes
        WriteHelper::writeInt16le($f, 0x00); // SnapToGrid
        WriteHelper::writeInt16le($f, 100); // GridInterval
        WriteHelper::writeInt16le($f, 0x01); // p9 curves?
        WriteHelper::writeInt16le($f, 0x00); // OptimizeEntryExitPoints
        WriteHelper::writeInt8($f, 0); // fromImageStringLength
        //  String FromImageFilename
        WriteHelper::writeFloat32le($f, 1.0);
        WriteHelper::writeFloat32le($f, 0.0);
        WriteHelper::writeFloat32le($f, 0.0);
        WriteHelper::writeFloat32le($f, 1.0);
        WriteHelper::writeFloat32le($f, 0.0);
        WriteHelper::writeFloat32le($f, 0.0);
        WriteHelper::writeInt16le($f, 0); // numberOfProgrammableFillPatterns
        WriteHelper::writeInt16le($f, 0); // numberOfMotifPatterns
        WriteHelper::writeInt16le($f, 0); // featherPatternCount
        $countThread = count($chart);
        WriteHelper::writeInt16le($f, $countThread); // numberOfColors
        foreach ($chart as $thread) {
            self::writePesThread($f, $thread);
        }
        WriteHelper::writeInt16le($f, $distinctBlockObjects); // number of distinct blocks
    }

    /**
     * @param resource $f
     * @param array{0:list<int>, 1:list<int>} $colorInfo
     */
    public static function writePesAddendum($f, array $colorInfo): void
    {
        $colorIndexList = $colorInfo[0];
        $rgbList = $colorInfo[1];
        $count = count($colorIndexList);
        $bytes = '';
        foreach ($colorIndexList as $v) {
            $bytes .= chr(((int) $v) & 0xFF);
        }
        fwrite($f, $bytes);
        fwrite($f, str_repeat("\x20", max(0, 128 - $count)));
        for ($s = 0; $s < count($rgbList); $s++) {
            $blank = array_fill(0, 0x90, 0x00);
            $b = '';
            foreach ($blank as $v) {
                $b .= chr($v);
            }
            fwrite($f, $b);
        }
        foreach ($rgbList as $r) {
            WriteHelper::writeInt24le($f, $r);
        }
    }

    /** @param resource $f */
    public static function writePesString8($f, mixed $string): void
    {
        if ($string === null) {
            WriteHelper::writeInt8($f, 0);
            return;
        }
        $string = (string) $string;
        // Length prefix and cap are BYTE counts (reader reads bytes).
        $string = WriteHelper::truncateUtf8Bytes($string, 255);
        WriteHelper::writeInt8($f, strlen($string));
        WriteHelper::writeStringUtf8($f, $string);
    }

    /** @param resource $f */
    public static function writePesString16($f, mixed $string): void
    {
        if ($string === null) {
            WriteHelper::writeInt16le($f, 0);
            return;
        }
        $string = (string) $string;
        WriteHelper::writeInt16le($f, strlen($string));
        // 16 refers to the size write not the string encoding. Byte length.
        WriteHelper::writeStringUtf8($f, $string);
    }

    /** @param resource $f */
    public static function writePesThread($f, ?EmbThread $thread): void
    {
        self::writePesString8($f, $thread?->catalogNumber);
        WriteHelper::writeInt8($f, $thread?->getRed() ?? 0);
        WriteHelper::writeInt8($f, $thread?->getGreen() ?? 0);
        WriteHelper::writeInt8($f, $thread?->getBlue() ?? 0);
        WriteHelper::writeInt8($f, 0); // unknown
        WriteHelper::writeInt32le($f, 0xA); // A is custom color
        self::writePesString8($f, $thread?->description);
        self::writePesString8($f, $thread?->brand);
        self::writePesString8($f, $thread?->chart);
    }

    /**
     * @param resource $f
     * @param list<EmbThread|null> $chart
     * @return list<array{0:int,1:?int}>
     */
    public static function writePesBlocks($f, EmbPattern $pattern, array $chart, float|int $left, float|int $top, float|int $right, float|int $bottom, float|int $cx, float|int $cy): array
    {
        if (count($pattern->stitches) === 0) {
            return [];
        }

        self::writePesString16($f, self::EMB_ONE);
        $placeholder = self::writePesSewsegheader($f, $left, $top, $right, $bottom);
        WriteHelper::writeInt16le($f, 0xFFFF);
        WriteHelper::writeInt16le($f, 0x0000); // FFFF0000 means more blocks exist

        self::writePesString16($f, self::EMB_SEG);
        $data = self::writePesEmbsewsegSegments($f, $pattern, $chart, $left, $bottom, $cx, $cy);

        $sections = $data[0];
        $colorlog = $data[1];

        $currentPosition = ftell($f);
        fseek($f, $placeholder, SEEK_SET);
        WriteHelper::writeInt16le($f, $sections);
        fseek($f, $currentPosition, SEEK_SET); // patch final section count.

        // If there were addition embsewsegheaders or segments they would go here.

        WriteHelper::writeInt16le($f, 0x0000);
        WriteHelper::writeInt16le($f, 0x0000); // 00000000 means no more blocks.

        return $colorlog;
    }

    /**
     * @param resource $f
     * @return int placeholder position of the sections count
     */
    public static function writePesSewsegheader($f, float|int $left, float|int $top, float|int $right, float|int $bottom): int
    {
        $width = $right - $left;
        $height = $bottom - $top;
        $hoopHeight = 1800;
        $hoopWidth = 1300;
        WriteHelper::writeInt16le($f, 0); // left
        WriteHelper::writeInt16le($f, 0); // top
        WriteHelper::writeInt16le($f, 0); // right
        WriteHelper::writeInt16le($f, 0); // bottom
        WriteHelper::writeInt16le($f, 0); // left
        WriteHelper::writeInt16le($f, 0); // top
        WriteHelper::writeInt16le($f, 0); // right
        WriteHelper::writeInt16le($f, 0); // bottom
        $transX = 0;
        $transY = 0;
        $transX += 350.0;
        $transY += 100.0 + $height;
        $transX += $hoopWidth / 2;
        $transY += $hoopHeight / 2;
        $transX += -$width / 2;
        $transY += -$height / 2;
        WriteHelper::writeFloat32le($f, 1.0);
        WriteHelper::writeFloat32le($f, 0.0);
        WriteHelper::writeFloat32le($f, 0.0);
        WriteHelper::writeFloat32le($f, 1.0);
        WriteHelper::writeFloat32le($f, $transX);
        WriteHelper::writeFloat32le($f, $transY);

        WriteHelper::writeInt16le($f, 1);
        WriteHelper::writeInt16le($f, 0);
        WriteHelper::writeInt16le($f, 0);
        WriteHelper::writeInt16le($f, (int) $width);
        WriteHelper::writeInt16le($f, (int) $height);
        fwrite($f, "\x00\x00\x00\x00\x00\x00\x00\x00");

        $placeholderNeedsSectionData = ftell($f);
        // sections
        WriteHelper::writeInt16le($f, 0);
        return $placeholderNeedsSectionData;
    }

    /**
     * @param list<EmbThread|null> $chart
     * @return Generator<int, array{0:list<array{0:float|int,1:float|int}>, 1:?int, 2:int}>
     */
    public static function getAsSegmentsBlocks(EmbPattern $pattern, array $chart, float|int $adjustX, float|int $adjustY): Generator
    {
        $colorIndex = 0;
        $currentThread = $pattern->getThreadOrFiller($colorIndex);
        $colorIndex++;
        $colorCode = $currentThread->findNearestColorIndex($chart);
        $stitchedX = 0;
        $stitchedY = 0;
        foreach ($pattern->getAsCommandBlocks() as $commandBlock) {
            $block = [];
            $command = $commandBlock[0]->command & EmbConstant::COMMAND_MASK;
            if ($command === EmbConstant::JUMP) {
                $block[] = [$stitchedX - $adjustX, $stitchedY - $adjustY];
                $lastPos = $commandBlock[count($commandBlock) - 1];
                $block[] = [$lastPos->x - $adjustX, $lastPos->y - $adjustY];
                $flag = 1;
            } elseif ($command === EmbConstant::COLOR_CHANGE) {
                $currentThread = $pattern->getThreadOrFiller($colorIndex);
                $colorIndex++;
                $colorCode = $currentThread->findNearestColorIndex($chart);
                $flag = 1;
                continue;
            } elseif ($command === EmbConstant::STITCH) {
                foreach ($commandBlock as $stitch) {
                    $stitchedX = $stitch->x;
                    $stitchedY = $stitch->y;
                    $block[] = [$stitchedX - $adjustX, $stitchedY - $adjustY];
                }
                $flag = 0;
            } else {
                continue;
            }
            yield [$block, $colorCode, $flag];
        }
    }

    /**
     * @param resource $f
     * @param list<EmbThread|null> $chart
     * @return array{0:int, 1:list<array{0:int,1:?int}>}
     */
    public static function writePesEmbsewsegSegments($f, EmbPattern $pattern, array $chart, float|int $left, float|int $bottom, float|int $cx, float|int $cy): array
    {
        $section = 0;
        $colorlog = [];

        $previousColorCode = -1;
        $flag = -1;
        $adjustX = $left + $cx;
        $adjustY = $bottom + $cy;
        foreach (self::getAsSegmentsBlocks($pattern, $chart, $adjustX, $adjustY) as $segs) {
            if ($flag !== -1) {
                WriteHelper::writeInt16le($f, 0x8003); // section end.
            }
            $segments = $segs[0];
            $colorCode = $segs[1];
            $flag = $segs[2];

            if ($previousColorCode !== $colorCode) {
                $colorlog[] = [$section, $colorCode];
                $previousColorCode = $colorCode;
                // This must trigger first segment.
            }
            WriteHelper::writeInt16le($f, $flag);
            WriteHelper::writeInt16le($f, (int) $colorCode);
            WriteHelper::writeInt16le($f, count($segments));
            foreach ($segments as $seg) {
                WriteHelper::writeInt16le($f, (int) $seg[0]);
                WriteHelper::writeInt16le($f, (int) $seg[1]);
            }
            $section++;
        }

        WriteHelper::writeInt16le($f, count($colorlog));
        foreach ($colorlog as $logItem) {
            WriteHelper::writeInt16le($f, $logItem[0]);
            WriteHelper::writeInt16le($f, (int) $logItem[1]);
        }

        return [$section, $colorlog]; // how many sections, how color transitions.
    }
}
