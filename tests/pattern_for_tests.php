<?php

declare(strict_types=1);

namespace PyEmbroidery\Tests;

use PyEmbroidery\EmbConstant;
use PyEmbroidery\EmbFunctions;
use PyEmbroidery\EmbPattern;

/**
 * Port of upstream test/pattern_for_tests.py.
 * Random helpers are seeded for reproducibility (upstream used the
 * unseeded `random` module; assertions there are seed-insensitive).
 */
final class PatternForTests
{
    private static function evaluateLsystem(object $turtle, string $symbol, int $depth): void
    {
        // rules keyed by symbol name
        $rules = [
            'init' => ['a'],
            'a' => ['a', 'l', 'b', 'l', 'l', 'b', 'r', 'a', 'r', 'r', 'a', 'a', 'r', 'b', 'l'],
            'b' => ['r', 'a', 'l', 'b', 'b', 'l', 'l', 'b', 'l', 'a', 'r', 'r', 'a', 'r', 'b'],
        ];
        if ($depth <= 0 || !isset($rules[$symbol])) {
            self::applySymbol($turtle, $symbol);
            return;
        }
        foreach ($rules[$symbol] as $produced) {
            self::evaluateLsystem($turtle, $produced, $depth - 1);
        }
    }

    private static function applySymbol(object $turtle, string $symbol): void
    {
        match ($symbol) {
            'a', 'b' => $turtle->forward(20),
            'l' => $turtle->turn($turtle->turnAmount),
            'r' => $turtle->turn(-$turtle->turnAmount),
            default => null,
        };
    }

    private static function evaluateSerp(object $turtle, string $symbol, int $depth): void
    {
        $rules = [
            'init' => ['a'],
            'a' => ['b', 'l', 'a', 'l', 'b'],
            'b' => ['a', 'r', 'b', 'r', 'a'],
        ];
        if ($depth <= 0 || !isset($rules[$symbol])) {
            self::applySymbol($turtle, $symbol);
            return;
        }
        foreach ($rules[$symbol] as $produced) {
            self::evaluateSerp($turtle, $produced, $depth - 1);
        }
    }

    public static function getBigPattern(): EmbPattern
    {
        $pattern = new EmbPattern();
        $colors = ["red", "blue", "green", "grey", "gold", "ivory", "khaki", "oldlace", "olive", "pink", "purple", "tan", "violet", "white", "salmon", "lime"];
        foreach ($colors as $color) {
            $pattern->addBlock([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]], $color);
        }
        return $pattern;
    }

    public static function getShiftPattern(): EmbPattern
    {
        $pattern = new EmbPattern();
        $colors = ["red", "blue", "green", "grey", "gold", "ivory", "khaki", "oldlace", "olive", "pink", "purple", "tan", "violet", "white", "salmon", "lime"];
        foreach ($colors as $color) {
            $pattern->addBlock([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]], $color);
            $pattern->addCommand(EmbConstant::MATRIX_TRANSLATE, 25, 25);
            $pattern->addCommand(EmbConstant::MATRIX_ROTATE, 22.5);
        }
        return $pattern;
    }

    public static function getShiftPatternNeedles(): EmbPattern
    {
        $pattern = new EmbPattern();
        $pattern->add("red");
        $pattern->add("blue");
        $pattern->add("green");
        $pattern->add("grey");
        $pattern->add("gold");
        $pattern->add("ivory");
        $pattern->add("khaki");
        $pattern->add("oldlace");

        for ($i = 0; $i < 16; $i++) {
            $needle = ((15 - $i) % 8) + 1;
            $pattern->addCommand(EmbFunctions::encodeThreadChange(EmbConstant::COLOR_CHANGE, null, $needle));
            $pattern->add([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]]);
            $pattern->addCommand(EmbConstant::MATRIX_TRANSLATE, 25, 25);
            $pattern->addCommand(EmbConstant::MATRIX_ROTATE, 22.5);
        }
        return $pattern;
    }

    public static function getSmallShiftPatternNeedles(): EmbPattern
    {
        $pattern = new EmbPattern();
        $pattern->metadata("name", "pyem-test");
        $pattern->add("red");
        $pattern->add("blue");
        $pattern->add("green");
        $pattern->add("grey");
        $pattern->add("gold");
        $pattern->add("ivory");
        $pattern->add("khaki");
        $pattern->add("oldlace");

        foreach ([3, 2, 1] as $needle) {
            $pattern->needleChange($needle);
            $pattern->add([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]]);
            $pattern->addCommand(EmbConstant::MATRIX_TRANSLATE, 25, 25);
            $pattern->addCommand(EmbConstant::MATRIX_ROTATE, 360.0 / 3);
        }
        return $pattern;
    }

    public static function getShiftStopPattern(): EmbPattern
    {
        // Upstream sequence (each block followed by MATRIX_TRANSLATE +
        // MATRIX_ROTATE, except the final lime block), with STOPs between
        // the blocks listed below.
        $pattern = new EmbPattern();
        $seq = [
            "red", "STOP", "red", "green", "STOP", "green", "green", "ivory", "ivory", "STOP",
            "ivory", "olive", "olive", "STOP", "olive", "olive", "violet", "STOP", "white", "salmon", "lime",
        ];
        $lastIndex = count($seq) - 1;
        foreach ($seq as $i => $item) {
            if ($item === "STOP") {
                $pattern->addCommand(EmbConstant::STOP);
                continue;
            }
            $pattern->addBlock([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]], $item);
            if ($i !== $lastIndex) {
                $pattern->addCommand(EmbConstant::MATRIX_TRANSLATE, 25, 25);
                $pattern->addCommand(EmbConstant::MATRIX_ROTATE, 22.5);
            }
        }
        return $pattern;
    }

    public static function getSimpleStop(): EmbPattern
    {
        $pattern = new EmbPattern();
        $pattern->add([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]]);
        $pattern->stop();
        $pattern->add([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]]);
        return $pattern;
    }

    public static function getLongJump(): EmbPattern
    {
        $pattern = new EmbPattern();
        $pattern->addBlock([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]], "red");
        $pattern->addBlock([[3000, 3000], [3000, 3100], [3100, 3100], [3100, 3000], [3000, 3000]], "red");
        return $pattern;
    }

    public static function getSimplePattern(): EmbPattern
    {
        $pattern = new EmbPattern();
        $pattern->addBlock([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]], "red");
        $pattern->addBlock([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]], "blue");
        $pattern->addBlock([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]], "green");
        return $pattern;
    }

    private static function randUniform(float $a, float $b): float
    {
        mt_srand(1234);
        return $a + ($b - $a) * (mt_rand() / mt_getrandmax());
    }

    public static function getRandomPatternLarge(int $count = 1000): EmbPattern
    {
        $pattern = new EmbPattern();
        mt_srand(42);
        for ($i = 0; $i < $count; $i++) {
            $points = [];
            for ($k = 0; $k < 3; $k++) {
                $points[] = [
                    -500 + 1000 * (mt_rand() / mt_getrandmax()),
                    -500 + 1000 * (mt_rand() / mt_getrandmax()),
                ];
            }
            $pattern->addBlock($points, mt_rand(0, 0xFFFFFF));
        }
        return $pattern;
    }

    public static function getRandomPatternSmall(): EmbPattern
    {
        $pattern = new EmbPattern();
        mt_srand(42);
        $points = [];
        for ($k = 0; $k < 3; $k++) {
            $points[] = [-500 + 1000 * (mt_rand() / mt_getrandmax()), -500 + 1000 * (mt_rand() / mt_getrandmax())];
        }
        $pattern->addBlock($points, mt_rand(0, 0xFFFFFF));
        return $pattern;
    }

    public static function getRandomPatternSmallHalfs(): EmbPattern
    {
        $pattern = new EmbPattern();
        mt_srand(42);
        $points = [];
        for ($k = 0; $k < 3; $k++) {
            $points[] = [mt_rand(-500, 500) / 2.0, mt_rand(-500, 500) / 2.0];
        }
        $pattern->addBlock($points, mt_rand(0, 0xFFFFFF));
        return $pattern;
    }

    public static function getFractalPattern(): EmbPattern
    {
        $pattern = new EmbPattern();
        $turtle = new Turtle($pattern);
        $turtle->addGosper();
        $pattern->addCommand(EmbConstant::COLOR_BREAK);
        $turtle->move(500);
        $turtle->addSerp();
        $pattern->addCommand(EmbConstant::SEQUENCE_BREAK);
        $pattern->addCommand(EmbConstant::STOP);
        $turtle->move(50);
        $turtle->addSerp();
        $pattern->addCommand(EmbConstant::SEQUENCE_BREAK);
        $turtle->turn(-M_PI / 3);
        $turtle->move(500);
        $turtle->addSerp();
        $pattern->addCommand(EmbConstant::COLOR_BREAK);
        $turtle->turn(-M_PI / 3);
        $turtle->move(500); // 260, -450
        $turtle->addGosper();
        $pattern->addCommand(EmbConstant::END);
        return $pattern;
    }

    // exposed for Turtle
    public static function evalLsystem(object $turtle, string $symbol, int $depth): void
    {
        self::evaluateLsystem($turtle, $symbol, $depth);
    }

    public static function evalSerp(object $turtle, string $symbol, int $depth): void
    {
        self::evaluateSerp($turtle, $symbol, $depth);
    }
}

final class Turtle
{
    public float $angle = 0;
    public float $x = 0;
    public float $y = 0;
    public float $turnAmount;

    public function __construct(private EmbPattern $pattern)
    {
        $this->turnAmount = M_PI / 3;
    }

    public function forward(float $distance): void
    {
        $this->x += $distance * cos($this->angle);
        $this->y += $distance * sin($this->angle);
        $this->pattern->addStitchAbsolute(EmbConstant::STITCH, $this->x, $this->y);
    }

    public function turn(float $angle): void
    {
        $this->angle += $angle;
    }

    public function move(float $distance): void
    {
        $this->x += $distance * cos($this->angle);
        $this->y += $distance * sin($this->angle);
    }

    public function addGosper(): void
    {
        PatternForTests::evalLsystem($this, 'init', 3);
    }

    public function addSerp(): void
    {
        PatternForTests::evalSerp($this, 'init', 3);
    }
}
