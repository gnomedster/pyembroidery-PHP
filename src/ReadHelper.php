<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/ReadHelper.py.
 *
 * All methods take a PHP stream resource and mirror the Python
 * counterparts, returning null on short reads at EOF (Python: None).
 * PHP strings are byte arrays, so multi-byte reads use ord()/unpack().
 */
final class ReadHelper
{
    public static function signed8(int $b): int
    {
        if ($b > 127) {
            return -256 + $b;
        }
        return $b;
    }

    public static function signed16(int $v): int
    {
        $v &= 0xFFFF;
        if ($v > 0x7FFF) {
            return -0x10000 + $v;
        }
        return $v;
    }

    public static function signed24(int $v): int
    {
        $v &= 0xFFFFFF;
        if ($v > 0x7FFFFF) {
            return -0x1000000 + $v;
        }
        return $v;
    }

    /**
     * Reads exactly $n bytes (looping over short fread()s), or fewer at EOF.
     * @param resource $stream
     */
    public static function readBytes($stream, int $n): string
    {
        $data = '';
        $remaining = $n;
        while ($remaining > 0) {
            $chunk = fread($stream, min($remaining, 8192));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $data .= $chunk;
            $remaining -= strlen($chunk);
        }
        return $data;
    }

    /**
     * @param resource $stream
     * @return list<int>|list<null> signed bytes, null-padded entries become absent at EOF like Python
     */
    public static function readSigned($stream, int $n): array
    {
        $bytes = self::readBytes($stream, $n);
        $out = [];
        $len = strlen($bytes);
        for ($i = 0; $i < $len; $i++) {
            $out[] = self::signed8(ord($bytes[$i]));
        }
        return $out;
    }

    /** @param resource $stream */
    public static function readSint8($stream): ?int
    {
        $bytes = self::readBytes($stream, 1);
        if (strlen($bytes) === 1) {
            return self::signed8(ord($bytes));
        }
        return null;
    }

    /** @param resource $stream */
    public static function readInt8($stream): ?int
    {
        $bytes = self::readBytes($stream, 1);
        if (strlen($bytes) === 1) {
            return ord($bytes);
        }
        return null;
    }

    /** @param resource $stream */
    public static function readInt16le($stream): ?int
    {
        $bytes = self::readBytes($stream, 2);
        if (strlen($bytes) === 2) {
            return ord($bytes[0]) | (ord($bytes[1]) << 8);
        }
        return null;
    }

    /** @param resource $stream */
    public static function readInt16be($stream): ?int
    {
        $bytes = self::readBytes($stream, 2);
        if (strlen($bytes) === 2) {
            return ord($bytes[1]) | (ord($bytes[0]) << 8);
        }
        return null;
    }

    /** @param resource $stream */
    public static function readInt24le($stream): ?int
    {
        $bytes = self::readBytes($stream, 3);
        if (strlen($bytes) === 3) {
            return ord($bytes[0]) | (ord($bytes[1]) << 8) | (ord($bytes[2]) << 16);
        }
        return null;
    }

    /** @param resource $stream */
    public static function readInt24be($stream): ?int
    {
        $bytes = self::readBytes($stream, 3);
        if (strlen($bytes) === 3) {
            return ord($bytes[2]) | (ord($bytes[1]) << 8) | (ord($bytes[0]) << 16);
        }
        return null;
    }

    /** @param resource $stream */
    public static function readInt32le($stream): ?int
    {
        $bytes = self::readBytes($stream, 4);
        if (strlen($bytes) === 4) {
            return ord($bytes[0]) | (ord($bytes[1]) << 8) | (ord($bytes[2]) << 16) | (ord($bytes[3]) << 24);
        }
        return null;
    }

    /** @param resource $stream */
    public static function readInt32be($stream): ?int
    {
        $bytes = self::readBytes($stream, 4);
        if (strlen($bytes) === 4) {
            return ord($bytes[3]) | (ord($bytes[2]) << 8) | (ord($bytes[1]) << 16) | (ord($bytes[0]) << 24);
        }
        return null;
    }

    /** @param resource $stream */
    public static function readString8($stream, int $length): ?string
    {
        $bytes = self::readBytes($stream, $length);
        // Python decodes utf8 and yields None on UnicodeDecodeError.
        // PHP strings are bytes; validate UTF-8 instead. Short reads at EOF
        // return whatever bytes were available, mirroring Python (which
        // returns a shorter decode rather than failing).
        if (mb_check_encoding($bytes, 'UTF-8')) {
            return $bytes;
        }
        return null;
    }

    /** @param resource $stream */
    public static function readString16($stream, int $length): ?string
    {
        $bytes = self::readBytes($stream, $length);
        // Python's utf-16 decode honours a BOM and defaults to LE.
        // Convert UTF-16 (with BOM handling) to a PHP UTF-8 string.
        if (strlen($bytes) < 2) {
            return $bytes === '' ? '' : null;
        }
        $converted = @mb_convert_encoding($bytes, 'UTF-8', 'UTF-16');
        if ($converted === false) {
            return null;
        }
        return $converted;
    }
}
