<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/JsonReader.py.
 */
final class JsonReader
{
    public const bool READ_FILE_IN_TEXT_MODE = true;

    private static function decodedCommand(array $commandDict, string $name): int
    {
        $split = explode(" ", $name);
        if (!isset($commandDict[$split[0]])) {
            throw new \InvalidArgumentException("Unknown JSON command name '{$split[0]}'");
        }
        $command = $commandDict[$split[0]];
        foreach (array_slice($split, 1) as $sp) {
            if ($sp === '') {
                continue;
            }
            if ($sp[0] === "n") {
                $command |= ((int) substr($sp, 1) + 1) << 16;
            }
            if ($sp[0] === "o") {
                $command |= ((int) substr($sp, 1) + 1) << 24;
            }
            if ($sp[0] === "t") {
                $command |= ((int) substr($sp, 1) + 1) << 8;
            }
        }
        return $command;
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $content = stream_get_contents($f);
        $jsonObject = json_decode($content === false ? '' : $content, true);
        if (!is_array($jsonObject)) {
            throw new \RuntimeException("Invalid JSON embroidery data");
        }
        $commandDict = EmbFunctions::getCommandDictionary();
        $stitches = $jsonObject["stitches"] ?? [];
        $extras = $jsonObject["extras"] ?? [];
        $threadlist = $jsonObject["threadlist"] ?? [];
        foreach ($threadlist as $t) {
            $thread = new EmbThread((string) ($t["color"] ?? ''));
            $thread->description = $t["description"] ?? null;
            $thread->catalogNumber = $t["catalog_number"] ?? null;
            $thread->details = $t["details"] ?? null;
            $thread->brand = $t["brand"] ?? null;
            $thread->chart = $t["chart"] ?? null;
            $thread->weight = $t["weight"] ?? null;
            $out->addThread($thread);
        }
        foreach ($stitches as $s) {
            // Upstream appends directly without updating previous-position tracking.
            $out->stitches[] = new EmbStitch($s[0], $s[1], self::decodedCommand($commandDict, (string) $s[2]));
        }
        $out->extras = [...$out->extras, ...$extras];
    }
}
