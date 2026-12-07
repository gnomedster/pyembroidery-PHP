<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/InfReader.py.
 */
final class InfReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $u0 = ReadHelper::readInt32be($f);
        $u1 = ReadHelper::readInt32be($f);
        $u2 = ReadHelper::readInt32be($f);
        $numberOfColors = ReadHelper::readInt32be($f) ?? 0;
        for ($j = 0; $j < $numberOfColors; $j++) {
            $length = (ReadHelper::readInt16be($f) ?? 2) - 2; // 2 bytes of the length.
            $byteData = ReadHelper::readBytes($f, $length);
            if (strlen($byteData) !== $length) {
                break;
            }
            $red = ord($byteData[2] ?? "\x00");
            $green = ord($byteData[3] ?? "\x00");
            $blue = ord($byteData[4] ?? "\x00");
            $thread = new EmbThread();
            $thread->setColor($red, $green, $blue);
            $rest = substr($byteData, 7);
            $zeroPos = strpos($rest, "\x00");
            if ($zeroPos !== false) {
                $thread->description = substr($rest, 0, $zeroPos);
                $rest = substr($rest, $zeroPos + 1);
            }
            $zeroPos2 = strpos($rest, "\x00");
            if ($zeroPos2 !== false) {
                $thread->chart = substr($rest, 0, $zeroPos2);
            }
            $out->addThread($thread);
        }
    }
}
