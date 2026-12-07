<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/EmbMatrix.py - a 3x3 affine matrix stored as a
 * flat list of 9 numbers (row-major, translation in m[6], m[7]).
 */
class EmbMatrix
{
    /** @var list<float|int> */
    public array $m;

    /**
     * @param list<float|int>|null $m
     */
    public function __construct(?array $m = null)
    {
        $this->m = $m ?? self::getIdentity();
    }

    public function equals(self $other): bool
    {
        return $this->m == $other->m;
    }

    /**
     * Python __matmul__/@ operator equivalent.
     */
    public function multiply(self $other): self
    {
        return new self(self::matrixMultiply($this->m, $other->m));
    }

    public function multiplyInPlace(self $other): void
    {
        $this->m = self::matrixMultiply($this->m, $other->m);
    }

    public function __toString(): string
    {
        return sprintf(
            "[%3f, %3f, %3f\n %3f, %3f, %3f\n %3f, %3f, %3f]",
            ...$this->m
        );
    }

    /** @return list<float|int> */
    public function getMatrix(): array
    {
        return $this->m;
    }

    public function reset(): void
    {
        $this->m = self::getIdentity();
    }

    /**
     * Inverts the matrix in place (Python semantics: mutates $this).
     * The encoder calls inverse() twice around point mapping to
     * temporarily un-apply the current matrix, so this must mutate.
     */
    public function inverse(): void
    {
        $m = $this->m;
        $m48s75 = $m[4] * $m[8] - $m[7] * $m[5];
        $m38s56 = $m[5] * $m[6] - $m[3] * $m[8];
        $m37s46 = $m[3] * $m[7] - $m[4] * $m[6];
        $det = $m[0] * $m48s75 + $m[1] * $m38s56 + $m[2] * $m37s46;
        $inverseDet = 1.0 / (float) $det;
        $this->m = [
            $m48s75 * $inverseDet,
            ($m[2] * $m[7] - $m[1] * $m[8]) * $inverseDet,
            ($m[1] * $m[5] - $m[2] * $m[4]) * $inverseDet,
            $m38s56 * $inverseDet,
            ($m[0] * $m[8] - $m[2] * $m[6]) * $inverseDet,
            ($m[3] * $m[2] - $m[0] * $m[5]) * $inverseDet,
            $m37s46 * $inverseDet,
            ($m[6] * $m[1] - $m[0] * $m[7]) * $inverseDet,
            ($m[0] * $m[4] - $m[3] * $m[1]) * $inverseDet,
        ];
    }

    public function postScale(float|int $sx = 1, float|int|null $sy = null, float|int|null $x = 0, float|int|null $y = 0): void
    {
        if ($sy === null) {
            $sy = $sx;
        }
        if ($x === null) {
            $x = 0;
        }
        if ($y === null) {
            $y = 0;
        }
        if ($x == 0 && $y == 0) {
            $this->m = self::matrixMultiply($this->m, self::getScale($sx, $sy));
        } else {
            $this->postTranslate($x, $y);
            $this->postScale($sx, $sy);
            $this->postTranslate(-$x, -$y);
        }
    }

    public function postTranslate(float|int $tx, float|int $ty): void
    {
        $this->m = self::matrixMultiply($this->m, self::getTranslate($tx, $ty));
    }

    public function postRotate(float|int $theta, float|int|null $x = 0, float|int|null $y = 0): void
    {
        if ($x === null) {
            $x = 0;
        }
        if ($y === null) {
            $y = 0;
        }
        if ($x == 0 && $y == 0) {
            $this->m = self::matrixMultiply($this->m, self::getRotate((float) $theta));
        } else {
            $this->postTranslate($x, $y);
            $this->postRotate($theta);
            $this->postTranslate(-$x, -$y);
        }
    }

    /**
     * @param iterable<array|EmbMatrix> $matrixList elements may be EmbMatrix or raw 9-lists
     */
    public function postCat(iterable $matrixList): void
    {
        foreach ($matrixList as $mx) {
            $this->m = self::matrixMultiply($this->m, $mx instanceof self ? $mx->m : $mx);
        }
    }

    public function preScale(float|int $sx = 1, float|int|null $sy = null): void
    {
        if ($sy === null) {
            $sy = $sx;
        }
        $this->m = self::matrixMultiply(self::getScale($sx, $sy), $this->m);
    }

    public function preTranslate(float|int $tx, float|int $ty): void
    {
        $this->m = self::matrixMultiply(self::getTranslate($tx, $ty), $this->m);
    }

    public function preRotate(float|int $theta): void
    {
        $this->m = self::matrixMultiply(self::getRotate((float) $theta), $this->m);
    }

    /**
     * @param iterable<array|EmbMatrix> $matrixList
     */
    public function preCat(iterable $matrixList): void
    {
        foreach ($matrixList as $mx) {
            $this->m = self::matrixMultiply($mx instanceof self ? $mx->m : $mx, $this->m);
        }
    }

    /**
     * Maps a point (or stitch) into matrix space.
     * Mirrors Python point_in_matrix_space: with one argument the value may
     * be an EmbStitch/array [x, y, command?] (command preserved if present);
     * with two arguments they are x and y scalars.
     *
     * @param EmbStitch|array{0:int|float,1:int|float,2?:int}|int|float $v0
     * @return list<int|float>
     */
    public function pointInMatrixSpace(mixed $v0, int|float|null $v1 = null): array
    {
        $m = $this->m;
        if ($v1 === null) {
            if ($v0 instanceof EmbStitch) {
                return [
                    $v0->x * $m[0] + $v0->y * $m[3] + $m[6],
                    $v0->x * $m[1] + $v0->y * $m[4] + $m[7],
                    $v0->command,
                ];
            }
            // array form
            if (array_key_exists(2, $v0)) {
                return [
                    $v0[0] * $m[0] + $v0[1] * $m[3] + $m[6],
                    $v0[0] * $m[1] + $v0[1] * $m[4] + $m[7],
                    $v0[2],
                ];
            }
            return [
                $v0[0] * $m[0] + $v0[1] * $m[3] + $m[6],
                $v0[0] * $m[1] + $v0[1] * $m[4] + $m[7],
            ];
        }
        return [
            $v0 * $m[0] + $v1 * $m[3] + $m[6],
            $v0 * $m[1] + $v1 * $m[4] + $m[7],
        ];
    }

    /**
     * Applies the matrix to a stitch in place (Python: mutates v[0], v[1]).
     *
     * @param EmbStitch|array{0:int|float,1:int|float} $v
     */
    public function apply(mixed &$v): void
    {
        $m = $this->m;
        if ($v instanceof EmbStitch) {
            $nx = $v->x * $m[0] + $v->y * $m[3] + $m[6];
            $ny = $v->x * $m[1] + $v->y * $m[4] + $m[7];
            $v->x = $nx;
            $v->y = $ny;
            return;
        }
        $nx = $v[0] * $m[0] + $v[1] * $m[3] + $m[6];
        $ny = $v[0] * $m[1] + $v[1] * $m[4] + $m[7];
        $v[0] = $nx;
        $v[1] = $ny;
    }

    /** @return list<int> */
    public static function getIdentity(): array
    {
        return [1, 0, 0, 0, 1, 0, 0, 0, 1];
    }

    /** @return list<int|float> */
    public static function getScale(float|int $sx, float|int|null $sy = null): array
    {
        if ($sy === null) {
            $sy = $sx;
        }
        return [$sx, 0, 0, 0, $sy, 0, 0, 0, 1];
    }

    /** @return list<int|float> */
    public static function getTranslate(float|int $tx, float|int $ty): array
    {
        return [1, 0, 0, 0, 1, 0, $tx, $ty, 1];
    }

    /** @return list<float|int> */
    public static function getRotate(float $thetaDegrees): array
    {
        $tau = M_PI * 2;
        $theta = $thetaDegrees * $tau / 360;
        $ct = cos($theta);
        $st = sin($theta);
        return [$ct, $st, 0, -$st, $ct, 0, 0, 0, 1];
    }

    /**
     * @param list<int|float> $m0
     * @param list<int|float> $m1
     * @return list<int|float>
     */
    public static function matrixMultiply(array $m0, array $m1): array
    {
        return [
            $m1[0] * $m0[0] + $m1[1] * $m0[3] + $m1[2] * $m0[6],
            $m1[0] * $m0[1] + $m1[1] * $m0[4] + $m1[2] * $m0[7],
            $m1[0] * $m0[2] + $m1[1] * $m0[5] + $m1[2] * $m0[8],
            $m1[3] * $m0[0] + $m1[4] * $m0[3] + $m1[5] * $m0[6],
            $m1[3] * $m0[1] + $m1[4] * $m0[4] + $m1[5] * $m0[7],
            $m1[3] * $m0[2] + $m1[4] * $m0[5] + $m1[5] * $m0[8],
            $m1[6] * $m0[0] + $m1[7] * $m0[3] + $m1[8] * $m0[6],
            $m1[6] * $m0[1] + $m1[7] * $m0[4] + $m1[8] * $m0[7],
            $m1[6] * $m0[2] + $m1[7] * $m0[5] + $m1[8] * $m0[8],
        ];
    }
}
