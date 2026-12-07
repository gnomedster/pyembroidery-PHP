<?php

declare(strict_types=1);

/**
 * Basic usage example. Run: php examples/basic.php
 * Writes demo files into the system temp directory and reads them back.
 */

use PyEmbroidery\EmbPattern;
use PyEmbroidery\PyEmbroidery;

require __DIR__ . '/../vendor/autoload.php';

$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pyembroidery_php_demo';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

// Compose a pattern: two coloured squares.
$pattern = new EmbPattern();
$pattern->metadata("name", "Demo Square");
$pattern->addBlock([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]], "red");
$pattern->addBlock([[200, 200], [200, 300], [300, 300], [300, 200], [200, 200]], "#0000ff");

PyEmbroidery::writeDst($pattern, "{$dir}/square.dst");
PyEmbroidery::writePes($pattern, "{$dir}/square.pes", ["version" => "6"]);
PyEmbroidery::writePng($pattern, "{$dir}/square.png", ["background" => 0xFFFFFF]);

$loaded = PyEmbroidery::readDst("{$dir}/square.dst");
echo "DST readback: ", $loaded->countStitches(), " stitches, ",
    $loaded->countStitchCommands(\PyEmbroidery\EmbConstant::COLOR_CHANGE), " colour changes\n";

// Convert DST -> JEF and read back by extension dispatch.
PyEmbroidery::convert("{$dir}/square.dst", "{$dir}/square.jef");
$jef = PyEmbroidery::read("{$dir}/square.jef");
echo "JEF readback: ", $jef->countStitches(), " stitches, ", $jef->countThreads(), " threads\n";

echo "Wrote demo files to {$dir}\n";
