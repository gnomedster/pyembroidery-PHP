<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PesReader.py.
 */
final class PesReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        $loadedThreadValues = [];
        $pesString = ReadHelper::readString8($f, 8);

        if ($pesString === "#PEC0001") {
            PecReader::readPec($f, $out, $loadedThreadValues);
            $out->interpolateDuplicateColorAsStop();
            return;
        }

        $pecBlockPosition = ReadHelper::readInt32le($f) ?? 0;

        // Ignoring several known PES versions, just abort and read PEC block
        // All versions allow, abort and read PEC block.
        // Metadata started appearing in V4
        // Threads appeared in V5.
        // We quickly abort if there are any complex items in the header.
        if ($pesString === "#PES0100") {
            $out->metadata("version", 10);
            self::readPesHeaderVersion10($f, $out, $loadedThreadValues);
        } elseif ($pesString === "#PES0090") {
            $out->metadata("version", 9);
            self::readPesHeaderVersion9($f, $out, $loadedThreadValues);
        } elseif ($pesString === "#PES0080") {
            $out->metadata("version", 8);
            self::readPesHeaderVersion8($f, $out, $loadedThreadValues);
        } elseif ($pesString === "#PES0070") {
            $out->metadata("version", 7);
            self::readPesHeaderVersion7($f, $out, $loadedThreadValues);
        } elseif ($pesString === "#PES0060") {
            $out->metadata("version", 6);
            self::readPesHeaderVersion6($f, $out, $loadedThreadValues);
        } elseif ($pesString === "#PES0050") {
            $out->metadata("version", 5);
            self::readPesHeaderVersion5($f, $out, $loadedThreadValues);
        } elseif ($pesString === "#PES0055") {
            $out->metadata("version", 5.5);
            self::readPesHeaderVersion5($f, $out, $loadedThreadValues);
        } elseif ($pesString === "#PES0056") {
            $out->metadata("version", 5.6);
            self::readPesHeaderVersion5($f, $out, $loadedThreadValues);
        } elseif ($pesString === "#PES0040") {
            $out->metadata("version", 4);
            self::readPesHeaderVersion4($f, $out);
        } elseif ($pesString === "#PES0030") {
            $out->metadata("version", 3);
        } elseif ($pesString === "#PES0022") {
            $out->metadata("version", 2.2);
        } elseif ($pesString === "#PES0020") {
            $out->metadata("version", 2);
        } elseif ($pesString === "#PES0001") {
            $out->metadata("version", 1);
            self::readPesHeaderVersion1($f, $out);
        } else {
            // Header is unrecognised.
        }
        // The stored PEC-block position is stream-absolute in files
        // written at a non-zero offset, but file-relative in files
        // written at offset 0 and later embedded/transplanted into a
        // container stream. Disambiguate by peeking for the PEC
        // block's "LA:" header at each candidate position.
        $pecTarget = $pecBlockPosition;
        if ($base !== 0) {
            foreach (array_values(array_unique([$pecBlockPosition, $base + $pecBlockPosition])) as $candidate) {
                $current = ftell($f);
                if ($current !== false && @fseek($f, $candidate, SEEK_SET) === 0) {
                    $peek = ReadHelper::readBytes($f, 3);
                    fseek($f, $current, SEEK_SET);
                    if ($peek === "LA:") {
                        $pecTarget = $candidate;
                        break;
                    }
                }
            }
        }
        fseek($f, $pecTarget, SEEK_SET);
        PecReader::readPec($f, $out, $loadedThreadValues);
        $out->interpolateDuplicateColorAsStop();
    }

    /** @param resource $f */
    public static function readPesString($f): ?string
    {
        $length = ReadHelper::readInt8($f);
        if ($length === null || $length === 0) {
            return null;
        }
        return ReadHelper::readString8($f, $length);
    }

    /** @param resource $f */
    public static function readPesMetadata($f, EmbPattern $out): void
    {
        $v = self::readPesString($f);
        if ($v !== null && strlen($v) > 0) {
            $out->metadata("name", $v);
        }
        $v = self::readPesString($f);
        if ($v !== null && strlen($v) > 0) {
            $out->metadata("category", $v);
        }
        $v = self::readPesString($f);
        if ($v !== null && strlen($v) > 0) {
            $out->metadata("author", $v);
        }
        $v = self::readPesString($f);
        if ($v !== null && strlen($v) > 0) {
            $out->metadata("keywords", $v);
        }
        $v = self::readPesString($f);
        if ($v !== null && strlen($v) > 0) {
            $out->metadata("comments", $v);
        }
    }

    /**
     * @param resource $f
     * @param list<EmbThread> $threadlist
     */
    public static function readPesThread($f, array &$threadlist): void
    {
        $thread = new EmbThread();
        $thread->catalogNumber = self::readPesString($f);
        $thread->color = 0xFF000000 | (ReadHelper::readInt24be($f) ?? 0);
        fseek($f, 5, SEEK_CUR);
        $thread->description = self::readPesString($f);
        $thread->brand = self::readPesString($f);
        $thread->chart = self::readPesString($f);
        $threadlist[] = $thread;
    }

    /** @param resource $f */
    public static function readPesHeaderVersion1($f, EmbPattern $out): void
    {
        // Nothing I care about.
    }

    /** @param resource $f */
    public static function readPesHeaderVersion4($f, EmbPattern $out): void
    {
        fseek($f, 4, SEEK_CUR);
        self::readPesMetadata($f, $out);
    }

    /**
     * Shared tail of versions 5-10 differing only in skip lengths and
     * the metadata key for the image string; parameters preserve the
     * upstream per-version behaviour exactly.
     *
     * @param resource $f
     * @param list<EmbThread> $threadlist
     */
    private static function readPesHeaderCommon($f, EmbPattern $out, array &$threadlist, int $imageSkip, int $afterImageSkip, string $imageKey, ?int $hoopSkip = null): void
    {
        fseek($f, 4, SEEK_CUR);
        self::readPesMetadata($f, $out);
        if ($hoopSkip !== null) {
            fseek($f, $hoopSkip, SEEK_CUR);
            $v = self::readPesString($f);
            if ($v !== null && strlen($v) > 0) {
                $out->metadata("hoop_name", $v);
            }
        }
        fseek($f, $imageSkip, SEEK_CUR);
        $v = self::readPesString($f);
        if ($v !== null && strlen($v) > 0) {
            $out->metadata($imageKey, $v);
        }
        fseek($f, $afterImageSkip, SEEK_CUR);
        $countProgrammableFills = ReadHelper::readInt16le($f);
        if ($countProgrammableFills !== 0) {
            return;
        }
        $countMotifs = ReadHelper::readInt16le($f);
        if ($countMotifs !== 0) {
            return;
        }
        $countFeatherPatterns = ReadHelper::readInt16le($f);
        if ($countFeatherPatterns !== 0) {
            return;
        }
        $countThreads = ReadHelper::readInt16le($f) ?? 0;
        for ($i = 0; $i < $countThreads; $i++) {
            self::readPesThread($f, $threadlist);
        }
    }

    /**
     * @param resource $f
     * @param list<EmbThread> $threadlist
     */
    public static function readPesHeaderVersion5($f, EmbPattern $out, array &$threadlist): void
    {
        // 24 skip here is for version 5 (36 in version 6)
        self::readPesHeaderCommon($f, $out, $threadlist, 24, 24, "image");
    }

    /**
     * @param resource $f
     * @param list<EmbThread> $threadlist
     */
    public static function readPesHeaderVersion6($f, EmbPattern $out, array &$threadlist): void
    {
        self::readPesHeaderCommon($f, $out, $threadlist, 36, 24, "image_file");
    }

    /**
     * @param resource $f
     * @param list<EmbThread> $threadlist
     */
    public static function readPesHeaderVersion7($f, EmbPattern $out, array &$threadlist): void
    {
        self::readPesHeaderCommon($f, $out, $threadlist, 36, 24, "image_file");
    }

    /**
     * @param resource $f
     * @param list<EmbThread> $threadlist
     */
    public static function readPesHeaderVersion8($f, EmbPattern $out, array &$threadlist): void
    {
        self::readPesHeaderCommon($f, $out, $threadlist, 38, 26, "image_file");
    }

    /**
     * @param resource $f
     * @param list<EmbThread> $threadlist
     */
    public static function readPesHeaderVersion9($f, EmbPattern $out, array &$threadlist): void
    {
        self::readPesHeaderCommon($f, $out, $threadlist, 30, 34, "image_file", 14);
    }

    /**
     * @param resource $f
     * @param list<EmbThread> $threadlist
     */
    public static function readPesHeaderVersion10($f, EmbPattern $out, array &$threadlist): void
    {
        self::readPesHeaderCommon($f, $out, $threadlist, 38, 34, "image_file", 14);
    }
}
