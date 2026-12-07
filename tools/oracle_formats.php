<?php

declare(strict_types=1);

/**
 * PHP mirror of oracle_formats.py.
 * Usage: php tools/oracle_formats.php <outdir>
 */

use PyEmbroidery\EmbPattern;
use PyEmbroidery\GenericWriter;
use PyEmbroidery\PyEmbroidery;
use PyEmbroidery\Tests\PatternForTests;

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../tests/pattern_for_tests.php';

$outdir = $argv[1];
if (!is_dir($outdir)) {
    mkdir($outdir, 0777, true);
}

$big = PatternForTests::getBigPattern();
$simple = PatternForTests::getSimplePattern();

PyEmbroidery::writeCsv($big, "{$outdir}/big.csv");
PyEmbroidery::writeCsv($big, "{$outdir}/big_delta.csv", ["version" => "delta"]);
PyEmbroidery::writeCsv($big, "{$outdir}/big_full.csv", ["version" => "full"]);
PyEmbroidery::writeCsv($big, "{$outdir}/big_encoded.csv", ["encode" => true]);
PyEmbroidery::writeJson($simple, "{$outdir}/simple.json");
PyEmbroidery::writeJson($big, "{$outdir}/big.json");
PyEmbroidery::writeTxt($simple, "{$outdir}/simple.txt");
PyEmbroidery::writeTxt($simple, "{$outdir}/simple_mimic.txt", ["mimic" => true]);
PyEmbroidery::writeGcode($simple, "{$outdir}/simple.gcode");
PyEmbroidery::writeGcode($big, "{$outdir}/big.gcode");
PyEmbroidery::writeSvg($simple, "{$outdir}/simple.svg");
PyEmbroidery::writeSvg($big, "{$outdir}/big.svg");

// GenericWriter gcode-dict case from upstream test_generic.py
$gcodeWriterDict = [
    "scale" => [-0.1, -0.1],
    "pattern_start" => "(STITCH_COUNT: {stitch_total})\n"
        . "(THREAD_COUNT: {color_change_count})\n"
        . "(EXTENTS_LEFT: {extents_left:.3f})\n"
        . "(EXTENTS_TOP: {extends_top:.3f})\n"
        . "(EXTENTS_RIGHT: {extends_right:.3f})\n"
        . "(EXTENTS_BOTTOM: {extends_bottom:.3f})\n"
        . "(EXTENTS_WIDTH: {extends_width:.3f})\n"
        . "(EXTENTS_HEIGHT: {extends_height:.3f})\n"
        . "(COMMAND_STITCH: {stitch_count})\n"
        . "(COMMAND_COLOR_CHANGE: {color_change_count})\n"
        . "(COMMAND_TRIM: {trim_count})\n"
        . "(COMMAND_STOP: {stop_count})\n"
        . "(COMMAND_END: {end_count})\n",
    "metadata_entry" => "({metadata_key}: {metadata_value})\n",
    "thread_entry" => "(Thread{thread_index}: {thread_color} {thread_description} {thread_brand} {thread_catalog_number})\n",
    "stitch" => "G00 X{x:.3f} Y{y:.3f}\nG00 Z{z:.1f}\n",
    "color_change" => "M00\n",
    "stop" => "M00\n",
    "end" => "M30\n",
];
$pattern = PatternForTests::getFractalPattern();
$pattern->fixColorCount();
EmbPattern::writeEmbroidery(GenericWriter::class, $pattern, "{$outdir}/fractal_generic.gcode", $gcodeWriterDict);

echo "wrote php outputs to {$outdir}\n";
