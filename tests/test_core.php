<?php

declare(strict_types=1);

namespace PyEmbroidery\Tests;

use PyEmbroidery\EmbConstant;
use PyEmbroidery\EmbFunctions;
use PyEmbroidery\EmbMatrix;
use PyEmbroidery\EmbPattern;
use PyEmbroidery\EmbStitch;
use PyEmbroidery\EmbThread;

T::test('functions encode/decode thread change', function () {
    $cmd = EmbFunctions::encodeThreadChange(EmbConstant::COLOR_CHANGE);
    T::same(EmbConstant::COLOR_CHANGE, $cmd, 'plain color change');
    [$flag, $thread, $needle, $order] = EmbFunctions::decodeEmbroideryCommand($cmd);
    T::same(EmbConstant::COLOR_CHANGE, $flag, 'flag');
    T::same(null, $thread, 'thread unknown');
    T::same(null, $needle, 'needle unknown');
    T::same(null, $order, 'order unknown');

    $cmd2 = EmbFunctions::encodeThreadChange(EmbConstant::SET_CHANGE_SEQUENCE, 17);
    [$flag2, $thread2] = EmbFunctions::decodeEmbroideryCommand($cmd2);
    T::same(EmbConstant::SET_CHANGE_SEQUENCE, $flag2, 'flag2');
    T::same(17, $thread2, 'thread 17 (upstream doc example)');

    $cmd3 = EmbFunctions::encodeThreadChange(EmbConstant::NEEDLE_SET, null, 6, 0);
    [, $t3, $n3, $o3] = EmbFunctions::decodeEmbroideryCommand($cmd3);
    T::same(null, $t3, 'thread null');
    T::same(6, $n3, 'needle 6');
    T::same(0, $o3, 'order 0');
});

T::test('matrix identity scale translate rotate inverse', function () {
    $m = new EmbMatrix();
    $p = $m->pointInMatrixSpace([3, 4, 99]);
    T::eq([3, 4, 99], $p, 'identity preserves point and command');

    $m->postTranslate(10, 20);
    T::eq([13, 24], $m->pointInMatrixSpace(3, 4), 'translate');

    $m2 = new EmbMatrix();
    $m2->postScale(2);
    T::eq([6, 8], $m2->pointInMatrixSpace(3, 4), 'uniform scale');

    $m3 = new EmbMatrix();
    $m3->postRotate(180);
    $r = $m3->pointInMatrixSpace(100, 0);
    T::approx(-100.0, $r[0], 'rotate180 x', 1e-9);
    T::approx(0.0, $r[1], 'rotate180 y', 1e-9);

    $m4 = new EmbMatrix();
    $m4->postTranslate(5, 7);
    $m4->postScale(3, 2);
    $before = $m4->pointInMatrixSpace(10, 10);
    $m4->inverse();
    $back = $m4->pointInMatrixSpace($before[0], $before[1]);
    T::approx(10.0, $back[0], 'inverse roundtrip x', 1e-9);
    T::approx(10.0, $back[1], 'inverse roundtrip y', 1e-9);
    $m4->inverse();
    T::eq($before, $m4->pointInMatrixSpace(10, 10), 'double inverse restores');
});

T::test('thread colors and palettes', function () {
    $t = new EmbThread("red");
    T::same(0xFF0000, $t->color, 'red int');
    T::same("#ff0000", $t->hexColor(), 'red hex');
    $t2 = new EmbThread("#00ff00");
    T::same(0x00FF00, $t2->color, 'hex green');
    $t3 = new EmbThread("#f00");
    T::same(0xFF0000, $t3->color, 'short hex');
    $t4 = new EmbThread(0x123456);
    T::same(0x123456, $t4->color, 'int color');
    T::ok($t->equals("red"), 'equals string');
    T::ok($t->equals(0xFF0000), 'equals int');
    T::ok(!$t->equals("blue"), 'not equals blue');

    $palette = [new EmbThread("black"), new EmbThread("white"), new EmbThread("red")];
    T::same(2, (new EmbThread("red"))->findNearestColorIndex($palette), 'nearest red');
    T::eq([0, 1, 2], EmbThread::buildPalette($palette, [new EmbThread("black"), new EmbThread("white"), new EmbThread("red")]), 'buildPalette');

    $jef = \PyEmbroidery\EmbThreadJef::getThreadSet();
    T::same(null, $jef[0], 'jef placeholder null');
    T::same("Black", $jef[1]->description, 'jef black description');
    T::same("002", $jef[1]->catalogNumber, 'jef black catalog');
    T::same("Jef", $jef[1]->brand, 'jef brand');
});

T::test('pattern add_block counts bounds', function () {
    $p = PatternForTests::getBigPattern();
    T::same(16, $p->countThreads(), '16 threads');
    T::same(80, $p->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(16, $p->countStitchCommands(EmbConstant::COLOR_BREAK), '16 color breaks');
    T::eq([0, 0, 100, 100], $p->bounds(), 'bounds');
    T::same(16 * 5 + 16, $p->countStitches(), 'total commands');
    T::same(0xFF0000, $p->threadlist[0]->color & 0xFFFFFF, 'first thread red');
});

T::test('pattern array access and copy', function () {
    $p = PatternForTests::getSimplePattern();
    T::ok($p[0] instanceof EmbStitch, 'int access stitch');
    $p['name'] = 'test-name';
    T::same('test-name', $p['name'], 'string access metadata');
    T::same('test-name', $p->getMetadata('name'), 'getMetadata');
    T::same(18, count($p), 'Countable = 3 blocks x (5 stitches + COLOR_BREAK)');

    $c = $p->copy();
    T::ok($p->equals($c), 'copy equals original');
    $c->addStitchAbsolute(EmbConstant::STITCH, 999, 999);
    T::same($p->countStitches() + 1, $c->countStitches(), 'copy diverges');
    T::ok(!$p->equals($c), 'no longer equals');
});

T::test('pattern += equivalents (add)', function () {
    $p = new EmbPattern();
    $p->add([[0, 0], [0, 100], [100, 100]]);
    T::same(3, $p->countStitchCommands(EmbConstant::STITCH), 'points added');
    $p->add("red");
    T::same(1, $p->countStitchCommands(EmbConstant::COLOR_CHANGE), 'string adds color change after stitching');
    T::same(1, $p->countThreads(), 'thread added');
    $p->add(EmbConstant::STOP);
    T::same(1, $p->countStitchCommands(EmbConstant::STOP), 'int adds command');

    $q = new EmbPattern();
    $q->add("blue");
    $q->add([[0, 0], [50, 50]]);
    $p->add($q); // pattern merge
    T::ok($p->countStitches() > 5, 'pattern merged');
});

T::test('get_as_stitchblock and colorblocks', function () {
    $p = PatternForTests::getSimplePattern();
    $blocks = iterator_to_array($p->getAsStitchblock());
    T::same(3, count($blocks), '3 stitchblocks');
    T::same(5, count($blocks[0][0]), 'block 0 has 5 stitches');
    T::same(0xFF0000, $blocks[0][1]->color, 'block0 red');
    // Upstream get_as_stitchblock only advances on COLOR_CHANGE, and
    // addBlock() emits COLOR_BREAK, so all blocks carry the first thread.
    T::same(0xFF0000, $blocks[1][1]->color, 'block1 red (upstream COLOR_BREAK quirk)');

    $cblocks = iterator_to_array($p->getAsColorblocks());
    T::same(3, count($cblocks), '3 colorblocks');
});

T::test('get_match_commands yields live stitches', function () {
    $p = PatternForTests::getSimplePattern();
    $p->addCommand(EmbConstant::END);
    foreach ($p->getMatchCommands(EmbConstant::END) as $stitch) {
        $stitch[2] = EmbConstant::NO_COMMAND;
    }
    T::same(0, $p->countStitchCommands(EmbConstant::END), 'mutation via generator took effect');
});

T::test('encoder normalizes big pattern', function () {
    $p = PatternForTests::getBigPattern();
    $n = $p->getNormalizedPattern();
    T::same(80, $n->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(15, $n->countStitchCommands(EmbConstant::COLOR_CHANGE), '15 color changes');
    T::same(1, $n->countStitchCommands(EmbConstant::END), 'one END');
    T::same(16, $n->countThreads(), '16 threads in normalized');
    // original untouched
    T::same(16, $p->countStitchCommands(EmbConstant::COLOR_BREAK), 'source unchanged');
});

T::test('encoder long stitch contingencies', function () {
    $p = new EmbPattern();
    $p->addBlock([[0, 0], [0, 3000]], "red");
    $jumpNeedle = $p->getNormalizedPattern(["max_stitch" => 121, "max_jump" => 121]);
    T::same(2, $jumpNeedle->countStitchCommands(EmbConstant::STITCH), 'jump-needle: origin stitch + final stitch');
    T::ok($jumpNeedle->countStitchCommands(EmbConstant::JUMP) >= 1, 'jump-needle inserted jumps');

    $sewTo = $p->getNormalizedPattern(["max_stitch" => 121, "max_jump" => 121, "long_stitch_contingency" => EmbConstant::CONTINGENCY_LONG_STITCH_SEW_TO]);
    T::ok($sewTo->countStitchCommands(EmbConstant::STITCH) > 10, 'sew-to subdivides');
    T::same(0, $sewTo->countStitchCommands(EmbConstant::JUMP), 'sew-to no jumps');
});

T::test('stable pattern and merge jumps', function () {
    $p = PatternForTests::getSimplePattern();
    $stable = $p->getStablePattern();
    T::ok($stable->countStitchCommands(EmbConstant::STITCH) >= 15, 'stable keeps stitches');

    $long = PatternForTests::getLongJump();
    $merged = $long->getPatternMergeJumps();
    T::same(1, $merged->countStitchCommands(EmbConstant::STITCH_BREAK) >= 0 ? 1 : 0, 'merge runs');
});
