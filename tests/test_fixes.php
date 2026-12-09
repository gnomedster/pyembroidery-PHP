<?php

declare(strict_types=1);

namespace PyEmbroidery\Tests;

use PyEmbroidery\ArtReader;
use PyEmbroidery\CompoundFileReader;
use PyEmbroidery\DatReader;
use PyEmbroidery\EmbCompress;
use PyEmbroidery\EmbConstant;
use PyEmbroidery\EmbFunctions;
use PyEmbroidery\EmbPattern;
use PyEmbroidery\EmbThread;
use PyEmbroidery\GenericWriter;
use PyEmbroidery\PecGraphics;
use PyEmbroidery\PyEmbroidery;

// Regression tests for deliberate fixes over upstream bugs/stubs.
// Each test names the upstream defect it covers.

T::test('fix: DatReader Barudan needle records no longer crash', function () {
    // Upstream calls non-existent needle_out() -> AttributeError.
    $stream = fopen('php://temp', 'r+b');
    fwrite($stream, chr(0x80) . chr(20) . chr(10)); // stitch(10,-20)
    fwrite($stream, chr(0x89) . chr(0) . chr(0));   // needle_change(1)
    fwrite($stream, chr(0x80) . chr(0) . chr(5));   // stitch(5,0)
    fwrite($stream, chr(0x98) . chr(0) . chr(0));   // end (command 0x18)
    rewind($stream);
    $pattern = new EmbPattern();
    DatReader::read($stream, $pattern);
    fclose($stream);
    T::same(2, $pattern->countStitchCommands(EmbConstant::STITCH), '2 stitches');
    T::same(1, $pattern->countStitchCommands(EmbConstant::NEEDLE_SET), '1 needle set');
    foreach ($pattern->getMatchCommands(EmbConstant::NEEDLE_SET) as $st) {
        T::same(1, EmbFunctions::decodeEmbroideryCommand($st->command)[2], 'needle 1');
    }
});

T::test('fix: PecGraphics clear actually clears', function () {
    $graphic = [1, 2, 255, 16];
    PecGraphics::clear($graphic);
    T::same([0, 0, 0, 0], $graphic, 'cleared in place');
    T::same(4, count(PecGraphics::create(10, 2)), 'create(10,2) -> ceil(10/8)*2 bytes');
});

T::test('fix: merge jumps merges every jump run', function () {
    $p = new EmbPattern();
    $p->addStitchAbsolute(EmbConstant::STITCH, 0, 0);
    $p->addStitchAbsolute(EmbConstant::JUMP, 10, 0);
    $p->addStitchAbsolute(EmbConstant::JUMP, 20, 0);
    $p->addStitchAbsolute(EmbConstant::STITCH, 20, 10);
    $p->addStitchAbsolute(EmbConstant::JUMP, 30, 10);
    $p->addStitchAbsolute(EmbConstant::JUMP, 40, 10);
    $p->addStitchAbsolute(EmbConstant::STITCH, 40, 20);
    $merged = $p->getPatternMergeJumps();
    T::same(2, $merged->countStitchCommands(EmbConstant::STITCH_BREAK), 'two jump runs -> two breaks');
});

T::test('fix: addPattern sy-only scale is applied', function () {
    $a = PatternForTests::getSimplePattern();
    $b = PatternForTests::getSimplePattern();
    $a->addPattern($b, sy: 2.0);
    T::same(1, $a->countStitchCommands(EmbConstant::MATRIX_SCALE), 'MATRIX_SCALE added for sy-only');
});

T::test('fix: filler thread is deterministic', function () {
    $t1 = EmbPattern::getRandomThread();
    $t2 = EmbPattern::getRandomThread();
    T::same($t1->color, $t2->color, 'filler colour stable');
    T::same(0x000000, $t1->color, 'filler is black');
    $p1 = PatternForTests::getFractalPattern()->getNormalizedPattern();
    $p2 = PatternForTests::getFractalPattern()->getNormalizedPattern();
    T::same(
        array_map(fn($t) => $t->color, $p1->threadlist),
        array_map(fn($t) => $t->color, $p2->threadlist),
        'normalized threadlists reproducible'
    );
});

T::test('fix: unique threadlist uses first-seen order', function () {
    $p = new EmbPattern();
    $p->addThread("red");
    $p->addThread("blue");
    $p->addThread("red");
    $p->addThread("green");
    $unique = $p->getUniqueThreadlist();
    T::same(
        [0xFF0000, 0x0000FF, 0x008000],
        array_map(fn($t) => $t->color & 0xFFFFFF, $unique),
        'first-seen order, duplicates removed'
    );
});

T::test('fix: extension aliases dispatch read and write', function () {
    $f = tmpPath("alias.u00");
    PyEmbroidery::writeU01(PatternForTests::getSimplePattern(), $f);
    $r = PyEmbroidery::read($f); // .u00 alias for u01
    T::notNull($r, 'u00 alias reads');
    T::same(15, $r->countStitchCommands(EmbConstant::STITCH), 'u00 stitches');

    $f2 = tmpPath("alias.u02");
    $r->write($f2); // write via alias extension
    T::ok(file_exists($f2), 'u02 alias writes');

    $f3 = tmpPath("alias.nc");
    PyEmbroidery::writeGcode(PatternForTests::getSimplePattern(), $f3);
    $r3 = PyEmbroidery::read($f3); // .nc alias for gcode
    T::notNull($r3, 'nc alias reads');
    unlink($f);
    unlink($f2);
    unlink($f3);
});

T::test('fix: PEC design name uses canonical lowercase key', function () {
    $f = tmpPath("named.pec");
    $p = PatternForTests::getSimplePattern();
    $p->metadata("name", "MyDesign");
    PyEmbroidery::writePec($p, $f);
    $r = PyEmbroidery::readPec($f);
    T::same("MyDesign", $r->getMetadata("name"), 'name survives PEC round trip under "name"');
    unlink($f);
});

T::test('fix: GenericWriter metadata_entry and stitch_first/last', function () {
    $p = PatternForTests::getSimplePattern();
    $p->metadata("name", "meta-test");
    $f = tmpPath("generic_firstlast.txt");
    EmbPattern::writeEmbroidery(GenericWriter::class, $p, $f, [
        "metadata_entry" => "({metadata_key}={metadata_value})\n",
        "segment" => "SEGMENT {cmd_str} {x},{y}\n",
        "stitch" => "STITCH {x},{y}\n",
        "stitch_first" => "FIRST {x},{y}\n",
        "stitch_last" => "LAST {x},{y}\n",
        "color_change" => "CC\n",
        "end" => "END\n",
    ]);
    $content = file_get_contents($f);
    T::ok(str_contains($content, "(name=meta-test)"), 'metadata_entry key=value');
    T::same(3, substr_count($content, "FIRST"), '3 first stitches');
    T::same(3, substr_count($content, "LAST"), '3 last stitches');
    T::same(9, substr_count($content, "STITCH"), '9 middle stitches (15 - 3 first - 3 last)');
    unlink($f);
});

T::test('fix: EmbCompress real compressor round-trips', function () {
    mt_srand(99);
    $random = '';
    for ($i = 0; $i < 3000; $i++) {
        $random .= chr(mt_rand(0, 255));
    }
    $binary = '';
    for ($i = 0; $i < 256; $i++) {
        $binary .= chr($i);
    }
    $cases = [
        '',
        'A',
        'Hello, embroidery!',
        str_repeat("Hello, embroidery! ", 100),
        str_repeat('a', 5000),
        $random,
        $binary . $binary,
        str_repeat("The quick brown fox. ", 300),
    ];
    foreach ($cases as $idx => $data) {
        $expanded = EmbCompress::expand(EmbCompress::compress($data));
        T::ok($expanded === $data, "case {$idx} round-trips (len " . strlen($data) . ")");
    }
    $compressed = EmbCompress::compress(str_repeat("Hello, embroidery! ", 100));
    T::ok(strlen($compressed) < 100, 'repetitive input actually compresses');
});

T::test('ext: HUS writer round-trips', function () {
    $f = tmpPath("big.hus");
    PyEmbroidery::writeHus(PatternForTests::getBigPattern(), $f);
    T::ok(filesize($f) > 42, 'hus file written');
    $r = PyEmbroidery::readHus($f);
    T::same(80, $r->countStitchCommands(EmbConstant::STITCH), '80 stitches');
    T::same(15, $r->countStitchCommands(EmbConstant::COLOR_CHANGE), '15 colour changes');
    T::same(16, $r->countThreads(), '16 threads');
    unlink($f);
});

T::test('ext: ART reader extracts Contents and stitches (regular + mini)', function () {
    foreach (["art_mini.art", "art_regular.art"] as $fixture) {
        $path = __DIR__ . "/../fixtures/{$fixture}";
        $cfb = CompoundFileReader::fromStream(fopen($path, 'rb'));
        T::ok($cfb->hasStream("Contents"), "{$fixture}: Contents stream present");
        T::ok(in_array("Contents", $cfb->streamNames(), true), "{$fixture}: stream listed");

        $pattern = PyEmbroidery::read($path);
        T::notNull($pattern, "{$fixture}: read by extension");
        T::same(3, $pattern->countStitchCommands(EmbConstant::STITCH), "{$fixture}: 3 stitches");
        T::same(1, $pattern->countStitchCommands(EmbConstant::COLOR_CHANGE), "{$fixture}: 1 colour change");
        T::same(1, $pattern->countStitchCommands(EmbConstant::JUMP), "{$fixture}: 1 jump");
        $contents = ArtReader::getContentsBytes($pattern);
        T::ok($contents !== null && str_starts_with($contents, "Bernina design"), "{$fixture}: inflated contents preserved");
        // absolute positions: (10,20) -> (10,30) -> cc -> (5,30) -> jump (15,30)
        $stitches = $pattern->stitches;
        T::same(6, count($stitches), "{$fixture}: 3 stitches + cc + jump + end");
        if (count($stitches) === 6) {
            T::eq([10, 20], [$stitches[0]->x, $stitches[0]->y], "{$fixture}: first stitch pos");
            T::eq([15, 30], [$stitches[4]->x, $stitches[4]->y], "{$fixture}: jump dest pos");
        }
    }

    // Numbered ART extension alias (.art80) dispatches to the reader.
    $alias = tmpPath("design.art80");
    copy(__DIR__ . "/../fixtures/art_mini.art", $alias);
    $viaAlias = PyEmbroidery::read($alias);
    T::notNull($viaAlias, 'art80 alias reads');
    T::same(3, $viaAlias->countStitchCommands(EmbConstant::STITCH), 'art80 stitches');
    unlink($alias);
});

T::test('fix: TBF CT0 double-digit needles', function () {
    $pattern = new EmbPattern();
    $pattern->addBlock([[0, 0], [0, 100]], "red");
    $pattern->needleChange(10);
    $pattern->addBlock([[0, 100], [100, 100]], "blue");
    $pattern->needleChange(15);
    $pattern->addBlock([[100, 100], [100, 0]], "green");
    $ct0 = tmpPath("out.ct0");
    PyEmbroidery::writeTbf($pattern, tmpPath("ct0.tbf"), ["ct0" => $ct0]);
    $content = file_get_contents($ct0);
    $ns1Pos = strpos($content, "NS1:");
    T::ok($ns1Pos !== false, 'CT0 NS1 section present');
    $segment = substr($content, (int) $ns1Pos, 40);
    T::ok(str_contains($segment, "10"), 'needle 10 written as two digits');
    T::ok(str_contains($segment, "15"), 'needle 15 written as two digits');
    unlink($ct0);
    unlink(tmpPath("ct0.tbf"));
});
