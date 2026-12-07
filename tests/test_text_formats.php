<?php

declare(strict_types=1);

namespace PyEmbroidery\Tests;

use PyEmbroidery\EmbConstant;
use PyEmbroidery\PyEmbroidery;

T::test('csv round trip (default lossless)', function () {
    $f = tmpPath("roundtrip.csv");
    $p = PatternForTests::getBigPattern();
    PyEmbroidery::writeCsv($p, $f);
    $r = PyEmbroidery::readCsv($f);
    T::notNull($r, 'csv read not null');
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(16, $r->countStitchCommands(EmbConstant::COLOR_BREAK), '16 color breaks preserved losslessly');
    T::same(16, $r->countThreads(), '16 threads');
    T::same(0xFF0000, $r->threadlist[0]->color, 'first thread red');
    unlink($f);
});

T::test('csv encoded round trip converts to color changes', function () {
    $f = tmpPath("encoded.csv");
    $p = PatternForTests::getBigPattern();
    PyEmbroidery::writeCsv($p, $f, ["encode" => true]);
    $r = PyEmbroidery::readCsv($f);
    T::same(15, $r->countStitchCommands(EmbConstant::COLOR_CHANGE), '15 color changes after encode');
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    unlink($f);
});

T::test('csv delta and full versions readable', function () {
    foreach (["delta", "full"] as $version) {
        $f = tmpPath("v_{$version}.csv");
        PyEmbroidery::writeCsv(PatternForTests::getSimplePattern(), $f, ["version" => $version]);
        $r = PyEmbroidery::readCsv($f);
        T::same(15, $r->countStitchCommands(EmbConstant::STITCH), "{$version}: 15 stitches");
        unlink($f);
    }
});

T::test('json round trip', function () {
    $f = tmpPath("roundtrip.json");
    $p = PatternForTests::getSimplePattern();
    $p->metadata("name", "json-test");
    PyEmbroidery::writeJson($p, $f);
    $r = PyEmbroidery::readJson($f);
    T::same(15, $r->countStitchCommands(EmbConstant::STITCH), '15 stitches');
    T::same(3, $r->countThreads(), '3 threads');
    T::same("json-test", $r->getMetadata("name"), 'metadata preserved');
    T::same(0xFF0000, $r->threadlist[0]->color, 'red preserved');
    unlink($f);
});

T::test('txt writer normal and mimic', function () {
    $p = PatternForTests::getSimplePattern();
    $f = tmpPath("out.txt");
    PyEmbroidery::writeTxt($p, $f);
    $lines = file($f);
    T::ok(count($lines) >= 15, 'normal txt has lines');
    T::ok(str_contains($lines[0], 'command:STITCH'), 'first line STITCH');
    unlink($f);

    $f2 = tmpPath("out_mimic.txt");
    PyEmbroidery::writeTxt($p, $f2, ["mimic" => true]);
    $lines2 = file($f2);
    T::ok(str_contains($lines2[0], 'flags:0'), 'mimic flags 0 for stitch');
    unlink($f2);
});

T::test('gcode writer and reader round trip', function () {
    $f = tmpPath("roundtrip.gcode");
    $p = PatternForTests::getSimplePattern();
    PyEmbroidery::writeGcode($p, $f);
    $content = file_get_contents($f);
    T::ok(str_contains($content, '(STITCH_COUNT: 18)'), 'header stitch count (15 stitches + 3 breaks encoded... actually normalized count)');
    $r = PyEmbroidery::readGcode($f);
    T::notNull($r, 'gcode read not null');
    T::ok($r->countStitchCommands(EmbConstant::STITCH) >= 15, 'gcode stitches read back');
    unlink($f);
});

T::test('svg writer produces paths', function () {
    $f = tmpPath("out.svg");
    PyEmbroidery::writeSvg(PatternForTests::getSimplePattern(), $f);
    $content = file_get_contents($f);
    T::ok(str_contains($content, '<svg'), 'svg root');
    T::ok(str_contains($content, '<path'), 'svg path');
    T::ok(str_contains($content, 'stroke="#ff0000"'), 'red stroke');
    unlink($f);
});

T::test('generic writer gcode dict matches format_map', function () {
    $f = tmpPath("generic.gcode");
    $p = PatternForTests::getSimplePattern();
    \PyEmbroidery\EmbPattern::writeEmbroidery(\PyEmbroidery\GenericWriter::class, $p, $f, [
        "pattern_start" => "(STITCH_COUNT: {stitch_total})\n",
        "stitch" => "G00 X{x:.3f} Y{y:.3f}\n",
        "end" => "M30\n",
    ]);
    $content = file_get_contents($f);
    T::ok(str_contains($content, '(STITCH_COUNT: 18)'), 'generic header');
    T::ok(str_contains($content, 'G00 X0.000 Y0.000'), 'generic stitch line');
    unlink($f);
});
