<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/ColWriter.py.
 */
final class ColWriter
{
    public const bool ENCODE = false;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        WriteHelper::writeStringUtf8($f, sprintf("%d\r\n", count($pattern->threadlist)));
        $index = 0;
        foreach ($pattern->threadlist as $thread) {
            WriteHelper::writeStringUtf8(
                $f,
                sprintf(
                    "%d,%d,%d,%d\r\n",
                    $index,
                    $thread->getRed(),
                    $thread->getGreen(),
                    $thread->getBlue()
                )
            );
            $index++;
        }
    }
}
