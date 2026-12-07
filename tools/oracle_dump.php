<?php

declare(strict_types=1);

/**
 * PHP mirror of oracle_dump.py: dumps normalized patterns as JSON.
 * Usage: php tools/oracle_dump.php <out.json>
 */

use PyEmbroidery\EmbConstant;
use PyEmbroidery\Tests\PatternForTests;

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../tests/pattern_for_tests.php';

$outPath = $argv[1];

$patterns = [
    "big" => fn() => PatternForTests::getBigPattern(),
    "shift" => fn() => PatternForTests::getShiftPattern(),
    "shift_needles" => fn() => PatternForTests::getShiftPatternNeedles(),
    "small_shift_needles" => fn() => PatternForTests::getSmallShiftPatternNeedles(),
    "shift_stop" => fn() => PatternForTests::getShiftStopPattern(),
    "simple_stop" => fn() => PatternForTests::getSimpleStop(),
    "long_jump" => fn() => PatternForTests::getLongJump(),
    "simple" => fn() => PatternForTests::getSimplePattern(),
    "fractal" => fn() => PatternForTests::getFractalPattern(),
];

$settings = [
    "default" => [],
    "dst_like" => ["max_stitch" => 121, "max_jump" => 121],
    "full_round" => ["max_stitch" => 121, "max_jump" => 121, "full_jump" => true, "round" => true],
    "needle_set" => [
        "max_stitch" => 121,
        "max_jump" => 121,
        "thread_change_command" => EmbConstant::NEEDLE_SET,
        "needle_count" => 3,
    ],
    "sew_to" => [
        "max_stitch" => 121,
        "max_jump" => 121,
        "long_stitch_contingency" => EmbConstant::CONTINGENCY_LONG_STITCH_SEW_TO,
    ],
    "tie" => [
        "max_stitch" => 121,
        "max_jump" => 121,
        "tie_on" => EmbConstant::CONTINGENCY_TIE_ON_THREE_SMALL,
        "tie_off" => EmbConstant::CONTINGENCY_TIE_OFF_THREE_SMALL,
    ],
];

$result = [];
foreach ($patterns as $pname => $maker) {
    $result[$pname] = [];
    foreach ($settings as $sname => $s) {
        $pattern = $maker();
        $normalized = $pattern->getNormalizedPattern($s);
        $result[$pname][$sname] = [
            "stitches" => array_map(fn($st) => [$st->x, $st->y, $st->command], $normalized->stitches),
            "thread_colors" => array_map(fn($t) => $t->color & 0xFFFFFF, $normalized->threadlist),
            "source_thread_count" => count($pattern->threadlist),
        ];
    }
}

file_put_contents($outPath, json_encode($result));
echo "wrote {$outPath}\n";
