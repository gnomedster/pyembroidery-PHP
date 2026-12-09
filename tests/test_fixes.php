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

// ---- Subagent audit fixes (A1-A6, B1-B7) ----

T::test('A1: corrupt JEF colour count fails fast instead of OOM', function () {
    $f = tmpPath("corrupt.jef");
    PyEmbroidery::writeJef(PatternForTests::getSimplePattern(), $f, ["date" => "20240101000000"]);
    $bytes = file_get_contents($f);
    // Colour count is the int32le at offset 24 (4 + 4 + 14 + 2).
    $bytes = substr_replace($bytes, pack('V', 100000000), 24, 4);
    file_put_contents($f, $bytes);
    $start = microtime(true);
    $r = PyEmbroidery::readJef($f);
    $elapsed = microtime(true) - $start;
    T::ok($elapsed < 2.0, "corrupt count handled quickly ({$elapsed}s)");
    T::ok(count($r->threadlist) < 1000, 'no phantom thread millions');
    unlink($f);
});

T::test('A1: JefWriter rejects non-14-char date setting', function () {
    $threw = false;
    try {
        PyEmbroidery::writeJef(PatternForTests::getSimplePattern(), tmpPath("baddate.jef"), ["date" => "2024"]);
    } catch (\InvalidArgumentException) {
        $threw = true;
    }
    T::ok($threw, 'short date throws InvalidArgumentException');
});

T::test('A2: encoder accepts boolean/numeric tie and flag settings', function () {
    $p = PatternForTests::getSimplePattern();
    $n = $p->getNormalizedPattern(["tie_on" => true, "tie_off" => false, "writes_speeds" => 1, "full_jump" => 0, "needle_count" => 5.0]);
    T::same(15, $n->countStitchCommands(EmbConstant::STITCH) >= 15 ? 15 : $n->countStitchCommands(EmbConstant::STITCH), 'encodes without TypeError');
    T::ok($n->countStitchCommands(EmbConstant::STITCH) > 15, 'tie_on lock stitches present');
});

T::test('A3: ArrayAccess append/negative/sparse semantics', function () {
    $p = new EmbPattern();
    $p[] = [1, 2, EmbConstant::STITCH];
    $p[] = [3, 4, EmbConstant::STITCH];
    T::same(2, count($p), 'append twice keeps both');
    T::eq([1, 2], [$p[0]->x, $p[0]->y], 'first appended intact');
    $p[-1] = [9, 9, EmbConstant::STITCH];
    T::eq([9, 9], [$p[1]->x, $p[1]->y], 'negative index replaces last');
    T::same(0x112233, EmbThread::colorHex("#112233"), 'valid hex still parses');
    T::same(null, EmbThread::colorHex("#gggggg"), 'invalid hex returns null cleanly');
    $t = new EmbThread();
    $t->set(["color" => null]);
    T::same(0, $t->color, 'null colour value ignored without warning');

    $threw = false;
    try {
        $p[10] = [0, 0, EmbConstant::STITCH];
    } catch (\OutOfBoundsException) {
        $threw = true;
    }
    T::ok($threw, 'sparse offset assignment throws');
});

T::test('A5: PES writer rejects unsupported versions', function () {
    foreach (["5", "unknown", "t", ""] as $v) {
        $threw = false;
        try {
            PyEmbroidery::writePes(PatternForTests::getSimplePattern(), tmpPath("badver.pes"), ["version" => $v]);
        } catch (\InvalidArgumentException) {
            $threw = true;
        }
        T::ok($threw, "version '{$v}' rejected");
    }
});

T::test('A6: GenericWriter numeric format specs match Python', function () {
    $fmt = fn(string $tpl, array $map) => GenericWriter::formatMap($tpl, $map);
    T::same('-0005', $fmt('{x:05}', ['x' => -5]), 'zero-pad after sign');
    T::same('1.23', $fmt('{x:.3}', ['x' => 1.234567]), 'bare precision = significant digits');
    T::same(' 42', $fmt('{x: }', ['x' => 42]), 'space sign');
    T::same(' 1.500000 ', $fmt('{x:^10f}', ['x' => 1.5]), 'centred float');
    T::same('+42', $fmt('{x:+}', ['x' => 42]), 'plus sign typeless');
});

T::test('B1: non-ASCII names/descriptions round-trip (VP3/PES/PEC)', function () {
    $desc = str_repeat('é', 30); // 30 chars, 60 bytes
    $p = new EmbPattern();
    $p->addBlock([[0, 0], [0, 100], [100, 100]], ["color" => "red", "description" => $desc]);
    $p->addBlock([[100, 100], [100, 0]], "blue");

    $fv = tmpPath("utf8.vp3");
    PyEmbroidery::writeVp3($p, $fv);
    $rv = PyEmbroidery::readVp3($fv);
    T::same(5, $rv->countStitchCommands(EmbConstant::STITCH), 'vp3 stitches survive multibyte desc');
    T::same($desc, $rv->threadlist[0]->description ?? null, 'vp3 description intact');
    unlink($fv);

    $cjk = str_repeat('中', 8);
    $p2 = PatternForTests::getSimplePattern();
    $p2->metadata("name", $cjk);
    $p2->metadata("author", str_repeat('é', 50));
    $fp = tmpPath("utf8.pes");
    PyEmbroidery::writePes($p2, $fp, ["version" => "6"]);
    $rp = PyEmbroidery::readPes($fp);
    T::same(15, $rp->countStitchCommands(EmbConstant::STITCH), 'pes stitches survive CJK name');
    T::ok(count($rp->threadlist) <= 4, 'pes thread count sane');
    unlink($fp);

    $fc = tmpPath("utf8.pec");
    PyEmbroidery::writePec($p2, $fc);
    $rc = PyEmbroidery::readPec($fc);
    T::same(15, $rc->countStitchCommands(EmbConstant::STITCH), 'pec stitches survive CJK name');
    T::ok(count($rc->threadlist) <= 4, 'pec thread count sane');
    unlink($fc);
});

T::test('B2: embedded streams at non-zero offset round-trip', function () {
    $p = PatternForTests::getSimplePattern();
    $writers = [
        'dst' => fn($s) => PyEmbroidery::writeDst($p, $s),
        'jef' => fn($s) => PyEmbroidery::writeJef($p, $s, ['date' => '20240101000000']),
        'hus' => fn($s) => PyEmbroidery::writeHus($p, $s),
        'pes' => fn($s) => PyEmbroidery::writePes($p, $s, ['version' => '6']),
    ];
    $readers = [
        'dst' => fn($s) => PyEmbroidery::readDst($s),
        'jef' => fn($s) => PyEmbroidery::readJef($s),
        'hus' => fn($s) => PyEmbroidery::readHus($s),
        'pes' => fn($s) => PyEmbroidery::readPes($s),
    ];
    foreach ($writers as $label => $write) {
        $s = fopen('php://temp', 'r+b');
        fwrite($s, str_repeat('P', 100));
        $write($s);
        fseek($s, 100);
        $r = $readers[$label]($s);
        T::same(15, $r->countStitchCommands(EmbConstant::STITCH), "{$label} written at offset 100 reads back");
        fclose($s);
    }

    // Transplanted PES file (written at 0, embedded at 100) also reads.
    $file = tmpPath("transplant.pes");
    PyEmbroidery::writePes($p, $file, ['version' => '1']);
    $bytes = file_get_contents($file);
    $s = fopen('php://temp', 'r+b');
    fwrite($s, str_repeat('P', 100) . $bytes);
    fseek($s, 100);
    $r = PyEmbroidery::readPes($s);
    T::same(15, $r->countStitchCommands(EmbConstant::STITCH), 'transplanted pes reads back');
    fclose($s);
    unlink($file);
});

T::test('B3: empty patterns write and read sanely', function () {
    $empty = new EmbPattern();
    foreach (['dst', 'exp', 'jef', 'pec', 'pes', 'vp3', 'u01', 'xxx', 'tbf'] as $ext) {
        $f = tmpPath("empty.{$ext}");
        $threw = null;
        try {
            $empty->write($f);
            $r = PyEmbroidery::read($f);
            T::notNull($r, "empty {$ext} readable");
            T::ok(count($r->threadlist) <= 2, "empty {$ext} thread count sane (" . count($r->threadlist) . ")");
        } catch (\Throwable $e) {
            $threw = $e;
        }
        T::same(null, $threw, "empty {$ext} does not throw" . ($threw ? ': ' . $threw->getMessage() : ''));
        if (file_exists($f)) {
            unlink($f);
        }
    }
});

T::test('B4: direct PEC write without END terminates properly; DST moved trim does not shift', function () {
    $p = new EmbPattern();
    $p->addBlock([[0, 0], [100, 0]], "red");
    $p->addBlock([[200, 0], [300, 0]], "blue");
    $s = fopen('php://temp', 'r+b');
    \PyEmbroidery\PecWriter::write($p, $s);
    rewind($s);
    $r = new EmbPattern();
    \PyEmbroidery\PecReader::read($s, $r);
    fclose($s);
    T::same(4, $r->countStitchCommands(EmbConstant::STITCH), 'pec direct no-END readback stitches exact');

    $d = new EmbPattern();
    $d->addStitchAbsolute(EmbConstant::STITCH, 0, 0);
    $d->addStitchRelative(EmbConstant::TRIM, 50, 50);
    $d->addStitchRelative(EmbConstant::STITCH, 10, 0);
    $ds = fopen('php://temp', 'r+b');
    \PyEmbroidery\DstWriter::write($d->getNormalizedPattern(), $ds);
    rewind($ds);
    $dr = PyEmbroidery::readDst($ds);
    fclose($ds);
    $last = $dr->stitches[count($dr->stitches) - 2];
    T::eq([60, 50], [$last->x, $last->y], 'dst following stitch lands at intended position');
});

T::test('B5: DST writes no phantom stitches for SLOW/FAST', function () {
    $p = new EmbPattern();
    $p->addBlock([[0, 0], [100, 0]], "red");
    $p->addCommand(EmbConstant::SLOW);
    $p->addStitchAbsolute(EmbConstant::STITCH, 200, 0);
    $p->addCommand(EmbConstant::FAST);
    $p->addStitchAbsolute(EmbConstant::STITCH, 300, 0);
    $f = tmpPath("speeds.dst");
    PyEmbroidery::writeDst($p, $f);
    $r = PyEmbroidery::readDst($f);
    T::same(4, $r->countStitchCommands(EmbConstant::STITCH), 'no phantom speed stitches');
    T::same(0, $r->countStitchCommands(EmbConstant::SLOW), 'no slow records');
    unlink($f);
});

T::test('B6: DST long-name header stays within 512 bytes', function () {
    $p = PatternForTests::getSimplePattern();
    $p->metadata("name", str_repeat('A', 600));
    $p->metadata("author", str_repeat('B', 600));
    $f = tmpPath("longname.dst");
    PyEmbroidery::writeDst($p, $f, ['version' => 'extended']);
    $data = file_get_contents($f);
    // Header text + \x1a fits inside the first 512 bytes, space-padded;
    // the first stitch record starts at byte 512.
    T::ok(str_contains(substr($data, 0, 512), "\x1a"), 'header terminator inside 512-byte block');
    T::same(3, ord($data[514]) & 0b11, 'first stitch record at byte 512');
    $r = PyEmbroidery::readDst($f);
    T::same(15, $r->countStitchCommands(EmbConstant::STITCH), 'stitches readable after long-name header');
    unlink($f);
});

T::test('B7: stateful reuse is safe (encoder, EmbCompress, GenericWriter closes)', function () {
    $encoder = new \PyEmbroidery\EmbEncoder();
    $srcA = new EmbPattern();
    $srcA->addCommand(EmbConstant::MATRIX_TRANSLATE, 1000, 0);
    $srcA->addBlock([[0, 0], [100, 0]], "red");
    $encoder->transcode($srcA, new EmbPattern());
    $srcB = new EmbPattern();
    $srcB->addBlock([[0, 0], [100, 0]], "red");
    $outB = new EmbPattern();
    $encoder->transcode($srcB, $outB);
    $maxX = max(array_map(fn($s) => $s->x, $outB->stitches));
    T::ok($maxX < 1000, 'encoder matrix does not leak across transcode() calls');

    $compressor = new EmbCompress();
    $first = $compressor->decompress(EmbCompress::compress('hello hello hello'));
    $second = $compressor->decompress(EmbCompress::compress('world world world'));
    T::same('hello hello hello', $first, 'first decompress');
    T::same('world world world', $second, 'second decompress on reused instance');

    // GenericWriter flushes BE/CE/DE even without an END segment.
    $gs = fopen('php://temp', 'r+b');
    $gp = new EmbPattern();
    $gp->addBlock([[0, 0], [100, 0]], "red");
    GenericWriter::write($gp, $gs, [
        'block_start' => '[B]', 'block_end' => '[/B]',
        'color_start' => '[C]', 'color_end' => '[/C]',
        'document_start' => '[D]', 'document_end' => '[/D]',
        'segment' => 'S',
    ]);
    rewind($gs);
    $gout = stream_get_contents($gs);
    fclose($gs);
    T::ok(str_contains((string) $gout, '[/B]'), 'block end template flushed without END');
    T::ok(str_contains((string) $gout, '[/C]'), 'colour end template flushed without END');
    T::ok(str_contains((string) $gout, '[/D]'), 'document end template flushed without END');
});
