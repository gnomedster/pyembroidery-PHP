<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/WriteHelper.py.
 *
 * All methods take a PHP stream resource. Values are masked to width
 * exactly as the Python versions mask with & 0xFF etc., so negative
 * signed values encode two's-complement as in Python.
 */
final class WriteHelper
{
    /**
     * @param resource $stream
     * @param iterable<int> $intArray
     */
    public static function writeIntArray8($stream, iterable $intArray): void
    {
        $bytes = '';
        foreach ($intArray as $value) {
            $bytes .= chr($value & 0xFF);
        }
        fwrite($stream, $bytes);
    }

    /** @param resource $stream */
    public static function writeInt8($stream, int $value): void
    {
        fwrite($stream, chr($value & 0xFF));
    }

    /** @param resource $stream */
    public static function writeInt16le($stream, int $value): void
    {
        fwrite($stream, pack('v', $value & 0xFFFF));
    }

    /** @param resource $stream */
    public static function writeInt16be($stream, int $value): void
    {
        fwrite($stream, pack('n', $value & 0xFFFF));
    }

    /** @param resource $stream */
    public static function writeInt24le($stream, int $value): void
    {
        fwrite($stream, chr($value & 0xFF) . chr(($value >> 8) & 0xFF) . chr(($value >> 16) & 0xFF));
    }

    /** @param resource $stream */
    public static function writeInt24be($stream, int $value): void
    {
        fwrite($stream, chr(($value >> 16) & 0xFF) . chr(($value >> 8) & 0xFF) . chr($value & 0xFF));
    }

    /** @param resource $stream */
    public static function writeInt32le($stream, int $value): void
    {
        fwrite($stream, pack('V', $value & 0xFFFFFFFF));
    }

    /** @param resource $stream */
    public static function writeInt32be($stream, int $value): void
    {
        fwrite($stream, pack('N', $value & 0xFFFFFFFF));
    }

    /** @param resource $stream */
    public static function writeFloat32le($stream, float|int $value): void
    {
        fwrite($stream, pack('g', (float) $value));
    }

    /** @param resource $stream */
    public static function writeString($stream, string $string, string $encoding = 'utf8'): void
    {
        fwrite($stream, $string);
    }

    /** @param resource $stream */
    public static function writeStringUtf8($stream, string $string): void
    {
        fwrite($stream, $string);
    }

    /**
     * Truncates a UTF-8 string to at most $maxBytes bytes without
     * splitting a multi-byte character. Used for fixed-width byte
     * fields (DST/PEC labels, PES strings) where counting characters
     * instead of bytes corrupts the file layout.
     */
    public static function truncateUtf8Bytes(string $string, int $maxBytes): string
    {
        if (strlen($string) <= $maxBytes) {
            return $string;
        }
        if (!mb_check_encoding($string, 'UTF-8')) {
            return substr($string, 0, $maxBytes);
        }
        while (strlen($string) > $maxBytes && $string !== '') {
            $string = mb_substr($string, 0, -1);
        }
        return $string;
    }
}
