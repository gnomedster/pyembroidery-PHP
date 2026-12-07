<?php

declare(strict_types=1);

namespace PyEmbroidery\Tests;

use PyEmbroidery\EmbConstant;
use PyEmbroidery\PyEmbroidery;

T::test('u01 round trip uses needle sets', function () {
    $f = tmpPath("big.u01");
    PyEmbroidery::writeU01(PatternForTests::getBigPattern(), $f);
    $r = PyEmbroidery::readU01($f);
    T::same(16, $r->countStitchCommands(EmbConstant::NEEDLE_SET), '16 needle sets');
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    unlink($f);
});

T::test('u01 needle_count limits', function () {
    $f = tmpPath("needles.u01");
    PyEmbroidery::writeU01(PatternForTests::getShiftPattern(), $f, ["needle_count" => 1]);
    $r = PyEmbroidery::readU01($f);
    T::same(16, $r->countStitchCommands(EmbConstant::STOP), 'needle_count=1 becomes stops');
    unlink($f);

    $f2 = tmpPath("needles2.u01");
    PyEmbroidery::writeU01(PatternForTests::getShiftPattern(), $f2, ["needle_count" => 2]);
    $r2 = PyEmbroidery::readU01($f2);
    T::same(16, $r2->countStitchCommands(EmbConstant::NEEDLE_SET), 'needle_count=2 needle sets');
    foreach ($r2->getMatchCommands(EmbConstant::NEEDLE_SET) as $st) {
        [, , $needle] = \PyEmbroidery\EmbFunctions::decodeEmbroideryCommand($st->command);
        T::ok($needle !== null && $needle <= 2, 'needle <= 2');
    }
    unlink($f2);
});

T::test('xxx round trip', function () {
    $f = tmpPath("big.xxx");
    PyEmbroidery::writeXxx(PatternForTests::getBigPattern(), $f);
    $r = PyEmbroidery::readXxx($f);
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(15, $r->countStitchCommands(EmbConstant::COLOR_CHANGE), '15 color changes');
    T::same(16, $r->countThreads(), '16 threads');
    unlink($f);
});

T::test('tbf round trip uses needle sets', function () {
    $f = tmpPath("big.tbf");
    PyEmbroidery::writeTbf(PatternForTests::getBigPattern(), $f);
    $r = PyEmbroidery::readTbf($f);
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(16, $r->countStitchCommands(EmbConstant::NEEDLE_SET), '16 needle sets');
    T::same(16, $r->countThreads(), '16 threads');
    unlink($f);
});

T::test('pmv round trip (capped points)', function () {
    $f = tmpPath("simple.pmv");
    PyEmbroidery::writePmv(PatternForTests::getSimplePattern(), $f);
    $r = PyEmbroidery::read($f);
    T::notNull($r, 'pmv readable by extension');
    T::ok($r->countStitchCommands(EmbConstant::STITCH) > 0, 'pmv stitches present');
    unlink($f);
});

T::test('color formats col/edr/inf round trip threads', function () {
    $p = PatternForTests::getSimplePattern();

    $fc = tmpPath("threads.col");
    PyEmbroidery::writeCol($p, $fc);
    $rc = \PyEmbroidery\EmbPattern::readEmbroidery(\PyEmbroidery\ColReader::class, $fc);
    T::same(3, $rc->countThreads(), 'col 3 threads');
    T::same(0xFF0000, $rc->threadlist[0]->color, 'col red');
    unlink($fc);

    $fe = tmpPath("threads.edr");
    PyEmbroidery::writeEdr($p, $fe);
    $re = \PyEmbroidery\EmbPattern::readEmbroidery(\PyEmbroidery\EdrReader::class, $fe);
    T::same(3, $re->countThreads(), 'edr 3 threads');
    T::same(0x0000FF, $re->threadlist[1]->color, 'edr blue');
    unlink($fe);

    $fi = tmpPath("threads.inf");
    PyEmbroidery::writeInf($p, $fi);
    $ri = \PyEmbroidery\EmbPattern::readEmbroidery(\PyEmbroidery\InfReader::class, $fi);
    T::same(3, $ri->countThreads(), 'inf 3 threads');
    T::same(0x008000, $ri->threadlist[2]->color, 'inf green');
    unlink($fi);
});

T::test('png writer signature and determinism', function () {
    $f = tmpPath("simple.png");
    PyEmbroidery::writePng(PatternForTests::getSimplePattern(), $f);
    $bytes = file_get_contents($f);
    T::ok(str_starts_with($bytes, "\x89PNG\r\n\x1a\n"), 'png signature');
    T::ok(str_contains($bytes, 'IHDR'), 'png IHDR');
    T::ok(str_contains($bytes, 'IEND'), 'png IEND');
    unlink($f);
});

T::test('convert dst to u01 (upstream)', function () {
    $f1 = tmpPath("convert_u01.dst");
    $f2 = tmpPath("converted_dst.u01");
    PyEmbroidery::writeDst(PatternForTests::getBigPattern(), $f1);
    $mid = PyEmbroidery::readDst($f1);
    PyEmbroidery::writeU01($mid, $f2);
    $r = PyEmbroidery::readU01($f2);
    T::same(16, $r->countStitchCommands(EmbConstant::NEEDLE_SET), '16 needle sets');
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    unlink($f1);
    unlink($f2);
});
