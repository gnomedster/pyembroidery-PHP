<?php

declare(strict_types=1);

/**
 * PHP mirror of read_fixtures.py.
 * Usage: php tools/read_fixtures.php <fixtures-dir> <out.json>
 */

use PyEmbroidery\PyEmbroidery;

require __DIR__ . '/../vendor/autoload.php';

$fixturesDir = $argv[1];
$outPath = $argv[2];

$result = [];
$files = glob($fixturesDir . '/*') ?: [];
sort($files);
foreach ($files as $path) {
    $name = basename($path);
    try {
        $pattern = PyEmbroidery::read($path);
        if ($pattern === null) {
            $result[$name] = ["error" => "returned None"];
            continue;
        }
        $extras = [];
        foreach ($pattern->extras as $k => $v) {
            if ((is_string($v) || is_int($v) || is_float($v)) && !str_starts_with((string) $k, "pec_graphic")) {
                $extras[$k] = $v;
            }
        }
        $result[$name] = [
            "stitches" => array_map(fn($s) => [$s->x, $s->y, $s->command], $pattern->stitches),
            "threads" => array_map(fn($t) => $t === null ? null : [$t->color & 0xFFFFFF, $t->description, $t->catalogNumber, $t->brand, $t->chart], $pattern->threadlist),
            "extras" => (object) $extras,
        ];
    } catch (\Throwable $e) {
        $result[$name] = ["error" => get_class($e) . ": " . $e->getMessage()];
    }
}

file_put_contents($outPath, json_encode($result));
echo "wrote {$outPath}\n";
