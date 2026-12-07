<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/ColReader.py.
 */
final class ColReader
{
    public const bool READ_FILE_IN_TEXT_MODE = true;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $countLine = fgets($f);
        $count = (int) trim($countLine === false ? '0' : $countLine);
        for ($i = 0; $i < $count; $i++) {
            $line = fgets($f);
            if ($line === false) {
                break;
            }
            $splits = explode(",", $line);
            $thread = new EmbThread();
            $thread->catalogNumber = $splits[0] ?? null;
            $thread->setColor((int) ($splits[1] ?? 0), (int) ($splits[2] ?? 0), (int) ($splits[3] ?? 0));
            $out->addThread($thread);
        }
    }
}
