<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Static facade mirroring the pyembroidery module-level functions
 * (pyembroidery/__init__.py + PyEmbroidery.py upstream):
 *
 *   pyembroidery.read_dst($file)     -> PyEmbroidery::readDst($file)
 *   pyembroidery.write_dst($p, $f)   -> PyEmbroidery::writeDst($p, $f)
 *   pyembroidery.read($file)         -> PyEmbroidery::read($file)
 *   pyembroidery.write($p, $file)    -> PyEmbroidery::write($p, $file)
 *   pyembroidery.convert($from, $to) -> PyEmbroidery::convert($from, $to)
 *
 * $stream arguments accept a filename string or an open PHP stream resource.
 */
final class PyEmbroidery
{
    /** @return list<array<string, mixed>> */
    public static function supportedFormats(): array
    {
        return EmbPattern::supportedFormats();
    }

    /** @param array<string, mixed>|null $settings */
    public static function convert(string $filenameFrom, string $filenameTo, ?array $settings = null): void
    {
        EmbPattern::convert($filenameFrom, $filenameTo, $settings);
    }

    public static function getExtensionByFilename(string $filename): string
    {
        return EmbPattern::getExtensionByFilename($filename);
    }

    // Readers ------------------------------------------------------------

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readEmbroidery(?string $reader, mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readEmbroidery($reader, $f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readDst(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readDst($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readPec(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readPec($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readPes(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readPes($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readExp(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readExp($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readVp3(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readVp3($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readJef(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readJef($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readU01(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readU01($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readCsv(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readCsv($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readJson(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readJson($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readGcode(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readGcode($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readXxx(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readXxx($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readTbf(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readTbf($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readHus(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readHus($f, $settings, $pattern);
    }

    /** @param string|resource $f @param array<string, mixed>|null $settings */
    public static function readArt(mixed $f, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::readArt($f, $settings, $pattern);
    }

    /** @param array<string, mixed>|null $settings */
    public static function read(string $filename, ?array $settings = null, ?EmbPattern $pattern = null): ?EmbPattern
    {
        return EmbPattern::staticRead($filename, $settings, $pattern);
    }

    // Writers ------------------------------------------------------------

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeEmbroidery(string $writer, EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeEmbroidery($writer, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeDst(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeDst($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writePec(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writePec($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writePes(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writePes($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeExp(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeExp($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeVp3(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeVp3($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeJef(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeJef($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeU01(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeU01($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeCsv(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeCsv($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeJson(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeJson($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeTxt(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeTxt($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeGcode(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeGcode($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeXxx(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeXxx($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeTbf(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeTbf($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeSvg(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeSvg($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writePng(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writePng($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writePmv(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writePmv($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeCol(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeCol($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeEdr(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeEdr($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeInf(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeInf($pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeHus(EmbPattern $pattern, mixed $stream, ?array $settings = null): void
    {
        EmbPattern::writeHus($pattern, $stream, $settings);
    }

    /** @param array<string, mixed>|null $settings */
    public static function write(EmbPattern $pattern, string $filename, ?array $settings = null): void
    {
        EmbPattern::staticWrite($pattern, $filename, $settings);
    }

    public static function isStr(mixed $obj): bool
    {
        return EmbPattern::isStr($obj);
    }
}
