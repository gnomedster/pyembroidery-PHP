<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/EdrReader.py.
 */
final class EdrReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        while (true) {
            $red = ReadHelper::readInt8($f);
            $green = ReadHelper::readInt8($f);
            $blue = ReadHelper::readInt8($f);
            if ($blue === null) {
                return;
            }
            fseek($f, 1, SEEK_CUR);
            $thread = new EmbThread();
            $thread->setColor($red ?? 0, $green ?? 0, $blue);
            $out->addThread($thread);
        }
    }
}
