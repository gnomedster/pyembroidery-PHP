<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/CsvReader.py.
 */
final class CsvReader
{
    public const bool READ_FILE_IN_TEXT_MODE = true;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $commandDict = EmbFunctions::getCommandDictionary();
        while (($row = fgetcsv($f)) !== false) {
            if ($row === [null] || count($row) === 0) {
                continue;
            }
            $first = (string) ($row[0] ?? '');
            if (str_contains($first, "*")) {
                $split = explode(" ", (string) ($row[2] ?? ''));
                if (!isset($commandDict[$split[0]])) {
                    throw new \InvalidArgumentException("Unknown CSV command name '{$split[0]}'");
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
                if (count($row) === 3) {
                    $out->addCommand($command);
                } else {
                    $out->addStitchAbsolute($command, (float) $row[3], (float) $row[4]);
                }
            } elseif (str_contains($first, "#")) {
                continue;
            } elseif (str_contains($first, "@")) {
                if (count($row) !== 3) {
                    continue;
                }
                $out->metadata((string) $row[1], (string) $row[2]);
            } elseif (str_contains($first, "$")) {
                $threadAdd = [];
                if (
                    count($row) === 7
                    && strlen((string) $row[2]) <= 3
                    && strlen((string) $row[3]) <= 3
                    && strlen((string) $row[4]) <= 3
                ) {
                    // This is an embroidermodder csv file.
                    // [THREAD_NUMBER], [RED], [GREEN], [BLUE], [DESCRIPTION], [CATALOG_NUMBER]
                    $threadAdd["rgb"] = [(int) $row[2], (int) $row[3], (int) $row[4]];
                    $threadAdd["description"] = $row[5];
                    $threadAdd["catalog"] = $row[6];
                } else {
                    if (array_key_exists(2, $row)) {
                        $threadAdd["rgb"] = $row[2];
                    }
                    if (array_key_exists(3, $row)) {
                        $threadAdd["name"] = $row[3];
                    }
                    if (array_key_exists(4, $row)) {
                        $threadAdd["brand"] = $row[4];
                    }
                    if (array_key_exists(5, $row)) {
                        $threadAdd["catalog"] = $row[5];
                    }
                    if (array_key_exists(6, $row)) {
                        $threadAdd["details"] = $row[6];
                    }
                    if (array_key_exists(7, $row)) {
                        $threadAdd["weight"] = $row[7];
                    }
                }
                $out->addThread($threadAdd);
            }
        }
    }
}
