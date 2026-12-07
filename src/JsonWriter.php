<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/JsonWriter.py.
 */
final class JsonWriter
{
    public const bool ENCODE = false;
    public const bool WRITE_FILE_IN_TEXT_MODE = true;

    private static function decodedName(array $names, int $data): string
    {
        $command = EmbFunctions::decodeEmbroideryCommand($data);
        if (!isset($names[$command[0]])) {
            return "UNKNOWN " . $data;
        }
        $name = $names[$command[0]];
        if ($command[1] !== null) {
            $name .= " t" . $command[1];
        }
        if ($command[2] !== null) {
            $name .= " n" . $command[2];
        }
        if ($command[3] !== null) {
            $name .= " o" . $command[3];
        }
        return $name;
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $names = EmbFunctions::getCommonNameDictionary();

        $metadata = [];
        foreach ($pattern->extras as $key => $value) {
            if (is_string($value) || is_int($value) || is_float($value)) {
                $metadata[$key] = $value;
            }
        }

        $jsonNormal = [
            "threadlist" => array_map(fn(EmbThread $thread) => [
                "color" => $thread->hexColor(),
                "description" => $thread->description,
                "catalog_number" => $thread->catalogNumber,
                "details" => $thread->details,
                "brand" => $thread->brand,
                "chart" => $thread->chart,
                "weight" => $thread->weight,
            ], $pattern->threadlist),
            "stitches" => array_map(fn(EmbStitch $s) => [$s->x, $s->y, self::decodedName($names, $s->command)], $pattern->stitches),
            // Python dict encodes as JSON object even when empty; PHP array would encode as [].
            "extras" => count($metadata) === 0 ? new \stdClass() : $metadata,
        ];

        $encoded = json_encode($jsonNormal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new \RuntimeException("JSON encoding failed: " . json_last_error_msg());
        }
        WriteHelper::writeStringUtf8($f, $encoded);
    }
}
