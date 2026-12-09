<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/TbfReader.py.
 */
final class TbfReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $base = ftell($f);
        $base = $base === false ? 0 : $base;
        fseek($f, $base + 0x83, SEEK_SET);
        $name = trim(ReadHelper::readString8($f, 0x10) ?? '');
        $out->metadata("name", $name);
        fseek($f, $base + 0x10A, SEEK_SET);
        $threadOrderBytes = ReadHelper::readBytes($f, 0x100);
        /** @var list<int> $threadOrder */
        $threadOrder = [];
        for ($i = 0; $i < strlen($threadOrderBytes); $i++) {
            $threadOrder[] = ord($threadOrderBytes[$i]);
        }
        fseek($f, $base + 0x20E, SEEK_SET);
        while (true) {
            if (ReadHelper::readInt8($f) === 0x45) {
                $thread = new EmbThread();
                $thread->color = ReadHelper::readInt24be($f) ?? 0;
                ReadHelper::readInt8($f); // Should be 0x20 " "
                $out->addThread($thread);
            } else {
                break;
            }
        }
        fseek($f, $base + 0x600, SEEK_SET);

        $needle = 0;
        while (true) {
            $bytes = ReadHelper::readBytes($f, 3);
            if (strlen($bytes) !== 3) {
                break;
            }
            $x = ord($bytes[0]);
            $y = ord($bytes[1]);
            $ctrl = ord($bytes[2]);
            if ($ctrl === 0x80) {
                $out->stitch(ReadHelper::signed8($x), -ReadHelper::signed8($y));
                continue;
            } elseif ($ctrl === 0x81) {
                $needleValue = $threadOrder[$needle] ?? 0;
                $needle++;
                if ($needleValue === 0) {
                    // Needle value 0, shouldn't typically exist, but if it does its considered stop.
                    $out->stop();
                } else {
                    $out->needleChange($needleValue);
                }
                continue;
            } elseif ($ctrl === 0x90) {
                if ($x === 0 && $y === 0) {
                    $out->trim();
                } else {
                    $out->move(ReadHelper::signed8($x), -ReadHelper::signed8($y));
                }
                continue;
            } elseif ($ctrl === 0x40) {
                $out->stop();
                continue;
            } elseif ($ctrl === 0x86) {
                $out->trim();
                continue;
            } elseif ($ctrl === 0x8F) {
                break;
            } else {
                break; // Dunno why it got here.
            }
        }
        $out->end();
    }
}
