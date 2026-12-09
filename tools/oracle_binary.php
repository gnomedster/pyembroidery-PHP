<?php

declare(strict_types=1);

/**
 * PHP mirror of oracle_binary.py.
 * Usage: php tools/oracle_binary.php <outdir>
 */

use PyEmbroidery\PyEmbroidery;
use PyEmbroidery\Tests\PatternForTests;

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../tests/pattern_for_tests.php';

$outdir = $argv[1];
if (!is_dir($outdir)) {
    mkdir($outdir, 0777, true);
}

$patterns = [
    "big" => fn() => PatternForTests::getBigPattern(),
    "shift" => fn() => PatternForTests::getShiftPattern(),
    "longjump" => fn() => PatternForTests::getLongJump(),
    "simple" => fn() => PatternForTests::getSimplePattern(),
    // NOTE: getSimpleStop is excluded - it specifies no threads, so both
    // implementations invent *random* filler threads (byte-nondeterministic).
];

foreach ($patterns as $name => $maker) {
    $p = $maker();
    PyEmbroidery::writeDst($p, "{$outdir}/{$name}.dst");
    PyEmbroidery::writeExp($p, "{$outdir}/{$name}.exp");
    PyEmbroidery::writeJef($p, "{$outdir}/{$name}.jef", ["date" => "20240101000000"]);
    PyEmbroidery::writePes($p, "{$outdir}/{$name}.pes", ["version" => "6"]);
    PyEmbroidery::writePes($p, "{$outdir}/{$name}_v1.pes", ["version" => "1"]);
    PyEmbroidery::writePes($p, "{$outdir}/{$name}_v6t.pes", ["version" => "6t"]);
    PyEmbroidery::writePes($p, "{$outdir}/{$name}_v1t.pes", ["version" => "1t"]);
    PyEmbroidery::writePec($p, "{$outdir}/{$name}.pec");
    PyEmbroidery::writeVp3($p, "{$outdir}/{$name}.vp3");
    PyEmbroidery::writeU01($p, "{$outdir}/{$name}.u01");
    PyEmbroidery::writeXxx($p, "{$outdir}/{$name}.xxx");
    PyEmbroidery::writeTbf($p, "{$outdir}/{$name}.tbf");
    \PyEmbroidery\EmbPattern::writeEmbroidery(\PyEmbroidery\PmvWriter::class, $p, "{$outdir}/{$name}.pmv");
    PyEmbroidery::write($p, "{$outdir}/{$name}.col");
    PyEmbroidery::write($p, "{$outdir}/{$name}.edr");
    PyEmbroidery::write($p, "{$outdir}/{$name}.inf");
    PyEmbroidery::writePng($p, "{$outdir}/{$name}.png");
    PyEmbroidery::writePng($p, "{$outdir}/{$name}_guides.png", ["background" => 0xFFFFFF, "linewidth" => 2, "guides" => true]);
    // HUS has no upstream writer; generate PHP-side only and verify by
    // reading it back with the Python HusReader.
    PyEmbroidery::writeHus($p, "{$outdir}/{$name}.hus");
}

$p = PatternForTests::getBigPattern();
$p->metadata("name", "Extended Test");
$p->metadata("author", "Tester");
$p->metadata("copyright", "2024 Me");
PyEmbroidery::writeDst($p, "{$outdir}/big_extended.dst", ["version" => "extended"]);

echo "wrote php binary outputs to {$outdir}\n";
