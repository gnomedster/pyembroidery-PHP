<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/InfWriter.py.
 */
final class InfWriter
{
    public const bool ENCODE = false;

    /** @param resource $stream */
    public static function patchByteOffset($stream, int $offset): void
    {
        $currentPos = ftell($stream);
        fseek($stream, $offset, SEEK_SET); // Absolute position seek.
        $position = $currentPos - $offset - 4; // 4 bytes int32
        WriteHelper::writeInt32be($stream, $position);
        fseek($stream, $currentPos, SEEK_SET); // Absolute position seek.
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        WriteHelper::writeInt32be($f, 1);
        WriteHelper::writeInt32be($f, 8);
        $placeholder = ftell($f);
        WriteHelper::writeInt32be($f, 0); // Placeholder.
        WriteHelper::writeInt32be($f, count($pattern->threadlist));
        $index = 0;
        foreach ($pattern->threadlist as $thread) {
            $details = $thread->description ?? "Unknown";
            $chart = $thread->chart ?? "Unknown";
            WriteHelper::writeInt16be(
                $f,
                11 + strlen($details) + strlen($chart)
            ); // byte length: 2 + 2 + 1 + 1 + 1 + 2 + d + 1 + c + 1 = 11 + d + c
            WriteHelper::writeInt16be($f, $index); // record index
            $index++;
            WriteHelper::writeInt8($f, $thread->getRed());
            WriteHelper::writeInt8($f, $thread->getGreen());
            WriteHelper::writeInt8($f, $thread->getBlue());
            WriteHelper::writeInt16be($f, $index); // needle number
            WriteHelper::writeStringUtf8($f, $details);
            WriteHelper::writeInt8($f, 0);
            WriteHelper::writeStringUtf8($f, $chart);
            WriteHelper::writeInt8($f, 0);
        }
        self::patchByteOffset($f, $placeholder);
    }
}
