<?php

declare(strict_types=1);

namespace PyEmbroidery\Tests;

use PyEmbroidery\EmbConstant;
use PyEmbroidery\PyEmbroidery;

T::test('dst round trip', function () {
    $f = tmpPath("big.dst");
    PyEmbroidery::writeDst(PatternForTests::getBigPattern(), $f);
    $r = PyEmbroidery::readDst($f);
    T::notNull($r, 'dst read');
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(15, $r->countStitchCommands(EmbConstant::COLOR_CHANGE), '15 color changes');
    T::ok($r->stitches[0]->x == $r->stitches[count($r->stitches) - 1]->x, 'first/last x equal (square)');
    unlink($f);
});

T::test('exp round trip', function () {
    $f = tmpPath("big.exp");
    PyEmbroidery::writeExp(PatternForTests::getBigPattern(), $f);
    $r = PyEmbroidery::readExp($f);
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(15, $r->countStitchCommands(EmbConstant::COLOR_CHANGE), '15 color changes');
    unlink($f);
});

T::test('jef round trip', function () {
    $f = tmpPath("big.jef");
    PyEmbroidery::writeJef(PatternForTests::getBigPattern(), $f, ["date" => "20240101000000"]);
    $r = PyEmbroidery::readJef($f);
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(15, $r->countStitchCommands(EmbConstant::COLOR_CHANGE), '15 color changes');
    T::same(16, $r->countThreads(), '16 threads');
    unlink($f);
});

T::test('pes round trips (v1, v6, truncated)', function () {
    foreach (["1", "6", "1t", "6t"] as $version) {
        $f = tmpPath("big_{$version}.pes");
        PyEmbroidery::writePes(PatternForTests::getBigPattern(), $f, ["version" => $version]);
        $r = PyEmbroidery::readPes($f);
        T::notNull($r, "pes {$version} read");
        T::same(80, $r->countStitchCommands(EmbConstant::STITCH), "pes {$version}: 80 stitches");
        T::same(16, $r->countThreads(), "pes {$version}: 16 threads");
        unlink($f);
    }
});

T::test('pec round trip', function () {
    $f = tmpPath("big.pec");
    PyEmbroidery::writePec(PatternForTests::getBigPattern(), $f);
    $r = PyEmbroidery::readPec($f);
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(15, $r->countStitchCommands(EmbConstant::COLOR_CHANGE), '15 color changes');
    T::same(16, $r->countThreads(), '16 threads');
    unlink($f);
});

T::test('vp3 round trip', function () {
    $f = tmpPath("big.vp3");
    PyEmbroidery::writeVp3(PatternForTests::getBigPattern(), $f);
    $r = PyEmbroidery::readVp3($f);
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(15, $r->countStitchCommands(EmbConstant::COLOR_CHANGE), '15 color changes');
    T::same(16, $r->countThreads(), '16 threads');
    unlink($f);
});

T::test('dst extended header round trip', function () {
    $f = tmpPath("ext.dst");
    $p = PatternForTests::getBigPattern();
    $p->metadata("name", "Extended Test");
    $p->metadata("author", "Tester");
    $p->metadata("copyright", "2024 Me");
    PyEmbroidery::writeDst($p, $f, ["version" => "extended"]);
    $r = PyEmbroidery::readDst($f);
    T::same("Extended Test", $r->getMetadata("name"), 'name metadata');
    T::same("Tester", $r->getMetadata("author"), 'author metadata');
    T::same(16, $r->countThreads(), '16 threads from TC records');
    unlink($f);
});

T::test('convert dst to jef via facade', function () {
    $f1 = tmpPath("conv.dst");
    $f2 = tmpPath("conv.jef");
    PyEmbroidery::writeDst(PatternForTests::getBigPattern(), $f1);
    PyEmbroidery::convert($f1, $f2, ["date" => "20240101000000"]);
    $r = PyEmbroidery::readJef($f2);
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches after convert');
    T::same(15, $r->countStitchCommands(EmbConstant::COLOR_CHANGE), '15 color changes after convert');
    unlink($f1);
    unlink($f2);
});

T::test('pes thread reorder via SET_CHANGE_SEQUENCE (upstream test_embpattern)', function () {
    $f = tmpPath("reorder.pes");
    $shift = PatternForTests::getShiftPattern();
    $shift->addCommand(\PyEmbroidery\EmbFunctions::encodeThreadChange(EmbConstant::SET_CHANGE_SEQUENCE, 1, null, 0));
    $shift->addCommand(\PyEmbroidery\EmbFunctions::encodeThreadChange(EmbConstant::SET_CHANGE_SEQUENCE, 0, null, 1));
    $shift->addCommand(\PyEmbroidery\EmbFunctions::encodeThreadChange(EmbConstant::SET_CHANGE_SEQUENCE, 1, null, 0));
    T::same(0xFF0000, $shift->threadlist[0]->color & 0xFFFFFF, 'thread0 red before');
    T::same(0x0000FF, $shift->threadlist[1]->color & 0xFFFFFF, 'thread1 blue before');
    PyEmbroidery::writePes($shift, $f, ["version" => 6]);
    $r = PyEmbroidery::readPes($f);
    T::same(0x0000FF, $r->threadlist[0]->color & 0xFFFFFF, 'thread0 blue after reorder');
    T::same(0xFF0000, $r->threadlist[1]->color & 0xFFFFFF, 'thread1 red after reorder');
    unlink($f);
});
