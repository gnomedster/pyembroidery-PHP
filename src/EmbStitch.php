<?php

declare(strict_types=1);

namespace PyEmbroidery;

use ArrayAccess;
use JsonSerializable;

/**
 * A single stitch/command: absolute x, y and a (possibly packed) command.
 *
 * In Python this is the list [x, y, command]; stitch objects are shared
 * by reference, so consumers of generators like getMatchCommands() can
 * mutate in place ($stitch[2] = NO_COMMAND). This class preserves that
 * identity/mutation semantics while also offering typed properties.
 *
 * Coordinates are in 1/10 mm units (floats allowed). Y grows downwards.
 *
 * @implements ArrayAccess<int, int|float>
 */
final class EmbStitch implements ArrayAccess, JsonSerializable
{
    public float|int $x;
    public float|int $y;
    public int $command;

    public function __construct(float|int $x = 0, float|int $y = 0, int $command = EmbConstant::STITCH)
    {
        $this->x = $x;
        $this->y = $y;
        $this->command = $command;
    }

    /**
     * @param array{0?:int|float, 1?:int|float, 2?:int} $stitch
     */
    public static function fromArray(array $stitch): self
    {
        return new self($stitch[0] ?? 0, $stitch[1] ?? 0, (int) ($stitch[2] ?? EmbConstant::STITCH));
    }

    /** @return array{0:int|float, 1:int|float, 2:int} */
    public function toArray(): array
    {
        return [$this->x, $this->y, $this->command];
    }

    public function maskedCommand(): int
    {
        return $this->command & EmbConstant::COMMAND_MASK;
    }

    public function offsetExists(mixed $offset): bool
    {
        return $offset === 0 || $offset === 1 || $offset === 2;
    }

    public function offsetGet(mixed $offset): float|int
    {
        return match ($offset) {
            0 => $this->x,
            1 => $this->y,
            2 => $this->command,
            default => throw new \OutOfBoundsException("EmbStitch offset must be 0, 1 or 2"),
        };
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        match ($offset) {
            0 => $this->x = $value,
            1 => $this->y = $value,
            2 => $this->command = $value,
            default => throw new \OutOfBoundsException("EmbStitch offset must be 0, 1 or 2"),
        };
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException("EmbStitch elements cannot be unset");
    }

    /** @return array{0:int|float, 1:int|float, 2:int} */
    public function jsonSerialize(): array
    {
        return [$this->x, $this->y, $this->command];
    }

    public function __toString(): string
    {
        return sprintf('[%s, %s, %s]', $this->x, $this->y, $this->command);
    }
}
