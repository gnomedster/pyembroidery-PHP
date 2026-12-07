<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/EdrWriter.py.
 */
final class EdrWriter
{
    public const bool ENCODE = false;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        if (count($pattern->threadlist) > 0) {
            foreach ($pattern->threadlist as $thread) {
                WriteHelper::writeInt8($f, $thread->getRed());
                WriteHelper::writeInt8($f, $thread->getGreen());
                WriteHelper::writeInt8($f, $thread->getBlue());
                WriteHelper::writeInt8($f, 0);
            }
        }
    }
}
