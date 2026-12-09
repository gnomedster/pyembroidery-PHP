<?php

declare(strict_types=1);

namespace PyEmbroidery;

use ArrayAccess;
use Countable;
use Generator;
use IteratorAggregate;
use OutOfBoundsException;
use RuntimeException;
use Traversable;

/**
 * Port of pyembroidery/EmbPattern.py.
 *
 * An EmbPattern holds:
 *  - $stitches:   list of EmbStitch [x, y, command] (absolute, 1/10mm, +y down)
 *  - $threadlist: list of EmbThread
 *  - $extras:     metadata dict (name, author, category, keywords, comments, ...)
 *
 * Python dunder behaviours map as follows:
 *  - pattern[0] / pattern['name']  -> ArrayAccess (stitch / metadata)
 *  - len(pattern)                  -> Countable
 *  - iteration                     -> IteratorAggregate over stitches
 *  - pattern += x                  -> add() (PHP cannot overload += on objects)
 *  - pattern + other               -> plus()
 *  - pattern == other              -> equals()
 */
final class EmbPattern implements ArrayAccess, Countable, IteratorAggregate
{
    /** @var list<EmbStitch> */
    public array $stitches = [];

    /** @var list<EmbThread> */
    public array $threadlist = [];

    /** @var array<string, mixed> */
    public array $extras = [];

    private float|int $previousX = 0;
    private float|int $previousY = 0;

    /**
     * @param EmbPattern|string|null $patternOrFilename copy source, or filename to read
     * @param array<string, mixed>|null $settings
     */
    public function __construct(mixed $patternOrFilename = null, ?array $settings = null)
    {
        if ($patternOrFilename instanceof self) {
            $this->stitches = array_values($patternOrFilename->stitches);
            $this->threadlist = array_values($patternOrFilename->threadlist);
            $this->extras = [...$patternOrFilename->extras];
            $this->previousX = $patternOrFilename->previousX;
            $this->previousY = $patternOrFilename->previousY;
            return;
        }
        if (is_string($patternOrFilename)) {
            self::staticRead($patternOrFilename, $settings ?? [], $this);
        }
    }

    public function equals(mixed $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }
        if (count($this->stitches) !== count($other->stitches)) {
            return false;
        }
        foreach ($this->stitches as $i => $stitch) {
            $o = $other->stitches[$i];
            if ($stitch->x != $o->x || $stitch->y != $o->y || $stitch->command !== $o->command) {
                return false;
            }
        }
        if (count($this->threadlist) !== count($other->threadlist)) {
            return false;
        }
        foreach ($this->threadlist as $i => $thread) {
            if (!$thread->equals($other->threadlist[$i])) {
                return false;
            }
        }
        return $this->extras == $other->extras;
    }

    public function __toString(): string
    {
        if (isset($this->extras["name"])) {
            return sprintf("EmbPattern %s (commands: %3d, threads: %3d)", $this->extras["name"], count($this->stitches), count($this->threadlist));
        }
        return sprintf("EmbPattern (commands: %3d, threads: %3d)", count($this->stitches), count($this->threadlist));
    }

    public function count(): int
    {
        return count($this->stitches);
    }

    /** @return Traversable<int, EmbStitch> */
    public function getIterator(): Traversable
    {
        yield from $this->stitches;
    }

    /**
     * Normalizes a stitch offset: negative indexes count from the end
     * (Python list semantics). Returns the raw index, possibly out of
     * range; callers bounds-check.
     */
    private function normalizeStitchOffset(int $offset): int
    {
        return $offset < 0 ? count($this->stitches) + $offset : $offset;
    }

    public function offsetExists(mixed $offset): bool
    {
        if (is_string($offset)) {
            return isset($this->extras[$offset]);
        }
        if (!is_int($offset)) {
            return false;
        }
        $idx = $this->normalizeStitchOffset($offset);
        return $idx >= 0 && $idx < count($this->stitches);
    }

    public function offsetGet(mixed $offset): mixed
    {
        if (is_string($offset)) {
            if (!array_key_exists($offset, $this->extras)) {
                throw new OutOfBoundsException("EmbPattern metadata '{$offset}' not found");
            }
            return $this->extras[$offset];
        }
        if (!is_int($offset)) {
            throw new OutOfBoundsException("EmbPattern stitch index must be int or metadata string");
        }
        $idx = $this->normalizeStitchOffset($offset);
        if ($idx < 0 || $idx >= count($this->stitches)) {
            throw new OutOfBoundsException("EmbPattern stitch index {$offset} out of range");
        }
        return $this->stitches[$idx];
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (is_string($offset)) {
            $this->extras[$offset] = $value;
            return;
        }
        $stitch = self::toStitch($value);
        if ($offset === null) {
            // $pattern[] = $stitch append syntax (PHP passes null here;
            // using it as an array offset is deprecated and overwrites).
            $this->stitches[] = $stitch;
            return;
        }
        if (!is_int($offset)) {
            throw new OutOfBoundsException("EmbPattern stitch index must be int, null (append), or metadata string");
        }
        $idx = $this->normalizeStitchOffset($offset);
        if ($idx < 0 || $idx > count($this->stitches)) {
            throw new OutOfBoundsException("EmbPattern stitch index {$offset} out of range");
        }
        if ($idx === count($this->stitches)) {
            $this->stitches[] = $stitch;
        } else {
            $this->stitches[$idx] = $stitch;
        }
    }

    public function offsetUnset(mixed $offset): void
    {
        if (is_string($offset)) {
            unset($this->extras[$offset]);
            return;
        }
        if (!is_int($offset)) {
            throw new OutOfBoundsException("EmbPattern stitch index must be int or metadata string");
        }
        $idx = $this->normalizeStitchOffset($offset);
        if ($idx < 0 || $idx >= count($this->stitches)) {
            throw new OutOfBoundsException("EmbPattern stitch index {$offset} out of range");
        }
        array_splice($this->stitches, $idx, 1);
    }

    /** @param mixed $value */
    private static function toStitch(mixed $value): EmbStitch
    {
        if ($value instanceof EmbStitch) {
            return $value;
        }
        if (is_array($value)) {
            return EmbStitch::fromArray($value);
        }
        throw new \InvalidArgumentException("Stitch must be EmbStitch or [x, y, command] array");
    }

    /**
     * Shallow copy (Python __copy__): the stitch/thread arrays are copied,
     * the stitch/thread objects are shared.
     */
    public function copy(): self
    {
        $pattern = new self();
        $pattern->stitches = array_values($this->stitches);
        $pattern->threadlist = array_values($this->threadlist);
        $pattern->extras = [...$this->extras];
        $pattern->previousX = $this->previousX;
        $pattern->previousY = $this->previousY;
        return $pattern;
    }

    public function clear(): void
    {
        $this->stitches = [];
        $this->threadlist = [];
        $this->extras = [];
        $this->previousX = 0;
        $this->previousY = 0;
    }

    /** @param array<string, mixed> $settings */
    public function read(string $filename, array $settings = []): void
    {
        self::staticRead($filename, $settings, $this);
    }

    /** @param array<string, mixed> $settings */
    public function write(string $filename, array $settings = []): void
    {
        self::staticWrite($this, $filename, $settings);
    }

    // ------------------------------------------------------------------
    // Convenience stitch builders (relative unless *_abs).
    // ------------------------------------------------------------------

    public function move(float|int $dx = 0, float|int $dy = 0, ?int $position = null): void
    {
        if ($position === null) {
            $this->addStitchRelative(EmbConstant::JUMP, $dx, $dy);
        } else {
            $this->insertStitchRelative($position, EmbConstant::JUMP, $dx, $dy);
        }
    }

    public function moveAbs(float|int $x, float|int $y, ?int $position = null): void
    {
        if ($position === null) {
            $this->addStitchAbsolute(EmbConstant::JUMP, $x, $y);
        } else {
            $this->insert($position, EmbConstant::JUMP, $x, $y);
        }
    }

    public function stitch(float|int $dx = 0, float|int $dy = 0, ?int $position = null): void
    {
        if ($position === null) {
            $this->addStitchRelative(EmbConstant::STITCH, $dx, $dy);
        } else {
            $this->insertStitchRelative($position, EmbConstant::STITCH, $dx, $dy);
        }
    }

    public function stitchAbs(float|int $x, float|int $y, ?int $position = null): void
    {
        if ($position === null) {
            $this->addStitchAbsolute(EmbConstant::STITCH, $x, $y);
        } else {
            $this->insert($position, EmbConstant::STITCH, $x, $y);
        }
    }

    public function stop(float|int $dx = 0, float|int $dy = 0, ?int $position = null): void
    {
        if ($position === null) {
            $this->addStitchRelative(EmbConstant::STOP, $dx, $dy);
        } else {
            $this->insertStitchRelative($position, EmbConstant::STOP, $dx, $dy);
        }
    }

    public function trim(float|int $dx = 0, float|int $dy = 0, ?int $position = null): void
    {
        if ($position === null) {
            $this->addStitchRelative(EmbConstant::TRIM, $dx, $dy);
        } else {
            $this->insertStitchRelative($position, EmbConstant::TRIM, $dx, $dy);
        }
    }

    public function colorChange(float|int $dx = 0, float|int $dy = 0, ?int $position = null): void
    {
        if ($position === null) {
            $this->addStitchRelative(EmbConstant::COLOR_CHANGE, $dx, $dy);
        } else {
            $this->insertStitchRelative($position, EmbConstant::COLOR_CHANGE, $dx, $dy);
        }
    }

    public function needleChange(int $needle = 0, float|int $dx = 0, float|int $dy = 0, ?int $position = null): void
    {
        $cmd = EmbFunctions::encodeThreadChange(EmbConstant::NEEDLE_SET, null, $needle);
        if ($position === null) {
            $this->addStitchRelative($cmd, $dx, $dy);
        } else {
            $this->insertStitchRelative($position, $cmd, $dx, $dy);
        }
    }

    public function sequinEject(float|int $dx = 0, float|int $dy = 0, ?int $position = null): void
    {
        if ($position === null) {
            $this->addStitchRelative(EmbConstant::SEQUIN_EJECT, $dx, $dy);
        } else {
            $this->insertStitchRelative($position, EmbConstant::SEQUIN_EJECT, $dx, $dy);
        }
    }

    public function sequinMode(float|int $dx = 0, float|int $dy = 0, ?int $position = null): void
    {
        if ($position === null) {
            $this->addStitchRelative(EmbConstant::SEQUIN_MODE, $dx, $dy);
        } else {
            $this->insertStitchRelative($position, EmbConstant::SEQUIN_MODE, $dx, $dy);
        }
    }

    public function end(float|int $dx = 0, float|int $dy = 0, ?int $position = null): void
    {
        if ($position === null) {
            $this->addStitchRelative(EmbConstant::END, $dx, $dy);
        } else {
            $this->insertStitchRelative($position, EmbConstant::END, $dx, $dy);
        }
    }

    public function addThread(mixed $thread): void
    {
        if ($thread instanceof EmbThread) {
            $this->threadlist[] = $thread;
            return;
        }
        $threadObject = new EmbThread();
        $threadObject->set($thread);
        $this->threadlist[] = $threadObject;
    }

    public function metadata(string $name, mixed $data): void
    {
        $this->extras[$name] = $data;
    }

    public function getMetadata(string $name, mixed $default = null): mixed
    {
        return $this->extras[$name] ?? $default;
    }

    /** @return array{0:float|int,1:float|int,2:float|int,3:float|int} [minX, minY, maxX, maxY] */
    public function bounds(): array
    {
        $minX = INF;
        $minY = INF;
        $maxX = -INF;
        $maxY = -INF;
        foreach ($this->stitches as $stitch) {
            if ($stitch->x > $maxX) {
                $maxX = $stitch->x;
            }
            if ($stitch->x < $minX) {
                $minX = $stitch->x;
            }
            if ($stitch->y > $maxY) {
                $maxY = $stitch->y;
            }
            if ($stitch->y < $minY) {
                $minY = $stitch->y;
            }
        }
        return [$minX, $minY, $maxX, $maxY];
    }

    /** Alias of bounds() (Python: extents = bounds). */
    public function extents(): array
    {
        return $this->bounds();
    }

    public function countStitchCommands(int $command): int
    {
        $count = 0;
        foreach ($this->stitches as $stitch) {
            if (($stitch->command & EmbConstant::COMMAND_MASK) === $command) {
                $count++;
            }
        }
        return $count;
    }

    public function countColorChanges(): int
    {
        return $this->countStitchCommands(EmbConstant::COLOR_CHANGE);
    }

    public function countNeedleSets(): int
    {
        return $this->countStitchCommands(EmbConstant::NEEDLE_SET);
    }

    public function countStitches(): int
    {
        return count($this->stitches);
    }

    public function countThreads(): int
    {
        return count($this->threadlist);
    }

    /**
     * Deterministic filler thread for missing threadlist entries.
     *
     * Upstream invents a *random* colour here, which makes any output
     * file depending on it byte-nondeterministic between runs. We use
     * black instead, so encoding is reproducible. (The name is kept
     * for API compatibility with upstream's get_random_thread().)
     */
    public static function getRandomThread(): EmbThread
    {
        $thread = new EmbThread(0x000000);
        $thread->description = "Filler";
        return $thread;
    }

    public function getThreadOrFiller(int $index): EmbThread
    {
        if (count($this->threadlist) <= $index) {
            return self::getRandomThread();
        }
        return $this->threadlist[$index];
    }

    public function getThread(int $index): EmbThread
    {
        if (!isset($this->threadlist[$index])) {
            throw new OutOfBoundsException("Thread index {$index} out of range");
        }
        return $this->threadlist[$index];
    }

    /**
     * Yields live stitch objects (mutating them mutates the pattern,
     * exactly like Python).
     *
     * @return Generator<int, EmbStitch>
     */
    public function getMatchCommands(int $command): Generator
    {
        foreach ($this->stitches as $stitch) {
            if (($stitch->command & EmbConstant::COMMAND_MASK) === $command) {
                yield $stitch;
            }
        }
    }

    /**
     * @return Generator<int, array{0:list<EmbStitch>, 1:EmbThread}>
     */
    public function getAsStitchblock(): Generator
    {
        $stitchblock = [];
        $thread = $this->getThreadOrFiller(0);
        $threadIndex = 1;
        foreach ($this->stitches as $stitch) {
            $flags = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($flags === EmbConstant::STITCH) {
                $stitchblock[] = $stitch;
            } else {
                if (count($stitchblock) > 0) {
                    yield [$stitchblock, $thread];
                    $stitchblock = [];
                }
                if ($flags === EmbConstant::COLOR_CHANGE) {
                    $thread = $this->getThreadOrFiller($threadIndex);
                    $threadIndex++;
                }
            }
        }
        if (count($stitchblock) > 0) {
            yield [$stitchblock, $thread];
        }
    }

    /**
     * @return Generator<int, list<EmbStitch>>
     */
    public function getAsCommandBlocks(): Generator
    {
        $lastPos = 0;
        $lastCommand = EmbConstant::NO_COMMAND;
        foreach ($this->stitches as $pos => $stitch) {
            $command = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($command === $lastCommand || $lastCommand === EmbConstant::NO_COMMAND) {
                $lastCommand = $command;
                continue;
            }
            $lastCommand = $command;
            yield array_slice($this->stitches, $lastPos, $pos - $lastPos);
            $lastPos = $pos;
        }
        yield array_slice($this->stitches, $lastPos);
    }

    /**
     * @return Generator<int, array{0:list<EmbStitch>, 1:EmbThread}>
     */
    public function getAsColorblocks(): Generator
    {
        $threadIndex = 0;
        $colorblockStart = 0;
        $n = count($this->stitches);
        for ($pos = 0; $pos < $n; $pos++) {
            $command = $this->stitches[$pos]->command & EmbConstant::COMMAND_MASK;
            if ($command === EmbConstant::COLOR_BREAK) {
                if ($colorblockStart !== $pos) {
                    $thread = $this->getThreadOrFiller($threadIndex);
                    $threadIndex++;
                    yield [array_slice($this->stitches, $colorblockStart, $pos - $colorblockStart), $thread];
                }
                $colorblockStart = $pos + 1;
                continue;
            }
            if ($command === EmbConstant::COLOR_CHANGE) {
                $thread = $this->getThreadOrFiller($threadIndex);
                $threadIndex++;
                yield [array_slice($this->stitches, $colorblockStart, $pos - $colorblockStart + 1), $thread];
                $colorblockStart = $pos + 1;
                continue;
            }
            if ($command === EmbConstant::NEEDLE_SET && $colorblockStart !== $pos) {
                $thread = $this->getThreadOrFiller($threadIndex);
                $threadIndex++;
                yield [array_slice($this->stitches, $colorblockStart, $pos - $colorblockStart), $thread];
                $colorblockStart = $pos;
                continue;
            }
        }
        if ($colorblockStart !== $n) {
            $thread = $this->getThreadOrFiller($threadIndex);
            yield [array_slice($this->stitches, $colorblockStart), $thread];
        }
    }

    /**
     * Yields [pos, x, y, command, thread, needle, order].
     *
     * @return Generator<int, array{0:int,1:int|float,2:int|float,3:int,4:?int,5:?int,6:?int}>
     */
    public function getAsStitches(): Generator
    {
        foreach ($this->stitches as $pos => $stitch) {
            [$command, $thread, $needle, $order] = EmbFunctions::decodeEmbroideryCommand($stitch->command);
            yield [$pos, $stitch->x, $stitch->y, $command, $thread, $needle, $order];
        }
    }

    /** @return list<EmbThread> unique threads in first-seen order */
    public function getUniqueThreadlist(): array
    {
        // Upstream returns set(self.threadlist), whose CPython hash-table
        // order is implementation-defined. First-seen order is stable,
        // documented, and reproducible across runtimes.
        return EmbThread::uniqueThreadlist($this->threadlist);
    }

    /** @return list<EmbThread> */
    public function getSingletonThreadlist(): array
    {
        $singleton = [];
        $lastThread = null;
        foreach ($this->threadlist as $thread) {
            if ($lastThread === null || !$thread->equals($lastThread)) {
                $singleton[] = $thread;
            }
            $lastThread = $thread;
        }
        return $singleton;
    }

    public function moveCenterToOrigin(): void
    {
        $extents = $this->bounds();
        // Python round() is half-to-even.
        $cx = round(($extents[2] + $extents[0]) / 2.0, 0, PHP_ROUND_HALF_EVEN);
        $cy = round(($extents[3] + $extents[1]) / 2.0, 0, PHP_ROUND_HALF_EVEN);
        $this->translate(-$cx, -$cy);
    }

    public function translate(float|int $dx, float|int $dy): void
    {
        foreach ($this->stitches as $stitch) {
            $stitch->x += $dx;
            $stitch->y += $dy;
        }
    }

    public function transform(EmbMatrix $matrix): void
    {
        foreach ($this->stitches as $stitch) {
            $matrix->apply($stitch);
        }
    }

    /**
     * Ensure that there are threads for all color blocks.
     */
    public function fixColorCount(): void
    {
        $threadIndex = 0;
        $initColor = true;
        foreach ($this->stitches as $stitch) {
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($data === EmbConstant::STITCH || $data === EmbConstant::SEW_TO || $data === EmbConstant::NEEDLE_AT) {
                if ($initColor) {
                    $threadIndex++;
                    $initColor = false;
                }
            } elseif ($data === EmbConstant::COLOR_CHANGE || $data === EmbConstant::COLOR_BREAK || $data === EmbConstant::NEEDLE_SET) {
                $initColor = true;
            }
        }
        while (count($this->threadlist) < $threadIndex) {
            $this->addThread($this->getThreadOrFiller(count($this->threadlist)));
        }
    }

    public function addStitchAbsolute(int $cmd, float|int $x = 0, float|int $y = 0): void
    {
        $this->stitches[] = new EmbStitch($x, $y, $cmd);
        $this->previousX = $x;
        $this->previousY = $y;
    }

    public function addStitchRelative(int $cmd, float|int $dx = 0, float|int $dy = 0): void
    {
        $x = $this->previousX + $dx;
        $y = $this->previousY + $dy;
        $this->addStitchAbsolute($cmd, $x, $y);
    }

    /**
     * Insert a stitch relative to the stitch before the insertion point.
     * If position is at the end, behaves like addStitchRelative.
     */
    public function insertStitchRelative(?int $position, int $cmd, float|int $dx = 0, float|int $dy = 0): void
    {
        if ($position === null) {
            $this->addStitchRelative($cmd, $dx, $dy);
            return;
        }
        if ($position < 0) {
            $position += count($this->stitches); // make positive
        }
        if ($position === 0) {
            array_splice($this->stitches, 0, 0, [new EmbStitch($dx, $dy, $cmd)]);
        } elseif ($position === count($this->stitches)) {
            $this->addStitchRelative($cmd, $dx, $dy);
        } elseif ($position > 0 && $position < count($this->stitches)) {
            $p = $this->stitches[$position - 1];
            array_splice($this->stitches, $position, 0, [new EmbStitch($p->x + $dx, $p->y + $dy, $cmd)]);
        }
    }

    public function insert(int $position, int $cmd, float|int $x = 0, float|int $y = 0): void
    {
        array_splice($this->stitches, $position, 0, [new EmbStitch($x, $y, $cmd)]);
    }

    public function prependCommand(int $cmd, float|int $x = 0, float|int $y = 0): void
    {
        array_splice($this->stitches, 0, 0, [new EmbStitch($x, $y, $cmd)]);
    }

    /**
     * Add a command without treating parameters as locations (previous
     * position is not updated) - same as Python add_command.
     */
    public function addCommand(int $cmd, float|int $x = 0, float|int $y = 0): void
    {
        $this->stitches[] = new EmbStitch($x, $y, $cmd);
    }

    /**
     * @param iterable<mixed>|null $block list of [x, y, command?], list of EmbStitch,
     *                                     or flat numeric list [x0, y0, x1, y1, ...]
     * @param mixed $thread thread spec accepted by addThread()
     */
    public function addBlock(?iterable $block, mixed $thread = null): void
    {
        if ($thread !== null) {
            $this->addThread($thread);
        }
        if ($block === null) {
            return;
        }
        $block = is_array($block) ? array_values($block) : iterator_to_array($block);
        if (count($block) === 0) {
            return;
        }
        $v = $block[0];
        if ($v instanceof EmbStitch || is_array($v)) {
            foreach ($block as $item) {
                if ($item instanceof EmbStitch) {
                    $this->addStitchAbsolute($item->command, $item->x, $item->y);
                } else {
                    $cmd = $item[2] ?? EmbConstant::STITCH;
                    $this->addStitchAbsolute((int) $cmd, $item[0], $item[1]);
                }
            }
        } elseif (is_int($v) || is_float($v)) {
            $n = count($block);
            for ($i = 0; $i + 1 < $n; $i += 2) {
                $this->addStitchAbsolute(EmbConstant::STITCH, $block[$i], $block[$i + 1]);
            }
        }
        $this->addCommand(EmbConstant::COLOR_BREAK);
    }

    /**
     * @param array{0:iterable<mixed>, 1:EmbThread} $stitchblock [block, thread] as yielded by getAsStitchblock()
     */
    public function addStitchblock(array $stitchblock): void
    {
        $block = $stitchblock[0];
        $thread = $stitchblock[1];
        if (count($this->threadlist) === 0 || $thread !== $this->threadlist[count($this->threadlist) - 1]) {
            $this->threadlist[] = $thread;
            $this->addStitchRelative(EmbConstant::COLOR_BREAK);
        } else {
            $this->addStitchRelative(EmbConstant::SEQUENCE_BREAK);
        }
        foreach ($block as $stitch) {
            if ($stitch instanceof EmbStitch) {
                $this->addStitchAbsolute($stitch->command, $stitch->x, $stitch->y);
            } else {
                $this->addStitchAbsolute((int) $stitch[2], $stitch[0], $stitch[1]);
            }
        }
    }

    /**
     * Merges another pattern into this one.
     *
     * Accounts for edge conditions: a trailing END on this pattern is
     * removed; if the last color of this pattern equals the first color
     * of the next, the blocks merge; any prepended thread-change on the
     * incoming pattern is suppressed (turned into NO_COMMAND). Note the
     * incoming pattern's stitch objects are shared (Python behaviour),
     * so suppression mutates the source pattern's stitches too.
     */
    public function addPattern(self|string $pattern, float|int|null $dx = null, float|int|null $dy = null, float|int|null $sx = null, float|int|null $sy = null, float|int|null $rotate = null): void
    {
        if (is_string($pattern)) {
            $pattern = new self($pattern);
        }
        if (count($this->stitches) > 0 && $this->stitches[count($this->stitches) - 1]->command === EmbConstant::END) {
            array_pop($this->stitches); // Remove END, if exists
        }
        if ($dx !== null || $dy !== null) {
            $dx ??= 0;
            $dy ??= 0;
            $this->addCommand(EmbConstant::MATRIX_TRANSLATE, $dx, $dy);
        }
        // Upstream tests `sx is not None or sx is not None` (typo), so a
        // sy-only scale was silently dropped. Fixed: either triggers it,
        // the missing axis mirrors the given one.
        if ($sx !== null || $sy !== null) {
            if ($sx === null) {
                $sx = $sy;
            }
            if ($sy === null) {
                $sy = $sx;
            }
            $this->addCommand(EmbConstant::MATRIX_SCALE, $sx, $sy);
        }
        if ($rotate !== null) {
            $this->addCommand(EmbConstant::MATRIX_ROTATE, $rotate);
        }
        $this->fixColorCount();

        if (count($pattern->threadlist) > 0) {
            if (count($this->threadlist) > 0 && $pattern->threadlist[0]->equals($this->threadlist[count($this->threadlist) - 1])) {
                $this->threadlist = [...$this->threadlist, ...array_slice($pattern->threadlist, 1)];
            } else {
                $this->threadlist = [...$this->threadlist, ...$pattern->threadlist];
                $this->colorChange();
            }
        }
        $joinPosition = count($this->stitches);
        $this->stitches = [...$this->stitches, ...$pattern->stitches];

        $total = count($this->stitches);
        for ($i = $joinPosition; $i < $total; $i++) {
            $data = $this->stitches[$i]->command & EmbConstant::COMMAND_MASK;
            if ($data === EmbConstant::STITCH || $data === EmbConstant::SEW_TO || $data === EmbConstant::NEEDLE_AT) {
                break;
            } elseif ($data === EmbConstant::COLOR_CHANGE || $data === EmbConstant::COLOR_BREAK || $data === EmbConstant::NEEDLE_SET) {
                $this->stitches[$i]->command = EmbConstant::NO_COMMAND;
            }
        }
        // Update previous position tracking to the last appended stitch,
        // matching the state Python readers leave via add_stitch_absolute
        // calls inside add_pattern's extend (which does not update _previousX
        // either - but extended stitches were copied verbatim; keep ours
        // consistent with Python: _previousX unchanged by extend).
        $this->extras = [...$this->extras, ...$pattern->extras];
    }

    /**
     * Python __iadd__ equivalent.
     *
     * Accepts: EmbPattern (merge), EmbThread|string (add thread + color
     * change if any stitching exists), int (add command), list of
     * [x,y,cmd?]|EmbStitch, flat numeric list, or [key, value] metadata pair.
     */
    public function add(mixed $other): void
    {
        if ($other instanceof self) {
            $this->addPattern($other);
            return;
        }
        if ($other instanceof EmbThread || is_string($other)) {
            $this->addThread($other);
            foreach ($this->stitches as $stitch) {
                $data = $stitch->command & EmbConstant::COMMAND_MASK;
                if ($data === EmbConstant::STITCH || $data === EmbConstant::SEW_TO || $data === EmbConstant::NEEDLE_AT) {
                    $this->colorChange();
                    break; // Only add color change if stitching exists.
                }
            }
            return;
        }
        if (is_int($other)) {
            $this->addCommand($other);
            return;
        }
        if (is_array($other)) {
            if (count($other) === 0) {
                return;
            }
            $other = array_values($other);
            $v = $other[0];
            if ($v instanceof EmbStitch || is_array($v)) {
                foreach ($other as $item) {
                    if ($item instanceof EmbStitch) {
                        $this->addStitchAbsolute($item->command, $item->x, $item->y);
                    } else {
                        $cmd = $item[2] ?? EmbConstant::STITCH;
                        $this->addStitchAbsolute((int) $cmd, $item[0], $item[1]);
                    }
                }
                return;
            }
            if (is_int($v) || is_float($v)) {
                $n = count($other);
                for ($i = 0; $i + 1 < $n; $i += 2) {
                    $this->addStitchAbsolute(EmbConstant::STITCH, $other[$i], $other[$i + 1]);
                }
                return;
            }
            if (is_string($v)) {
                $this->extras[$v] = $other[1] ?? null;
                return;
            }
            throw new \InvalidArgumentException("Unsupported operand type for EmbPattern::add()");
        }
        throw new \InvalidArgumentException("Unsupported operand type for EmbPattern::add()");
    }

    /**
     * Python __add__ equivalent: returns a new pattern (copy + addPattern).
     */
    public function plus(self $other): self
    {
        $p = $this->copy();
        $p->addPattern($other);
        return $p;
    }

    /**
     * Processes a pattern replacing any duplicate colors in the threadlist as a stop.
     */
    public function interpolateDuplicateColorAsStop(): void
    {
        $threadIndex = 0;
        $initColor = true;
        $lastChange = null;
        foreach ($this->stitches as $position => $stitch) {
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($data === EmbConstant::STITCH || $data === EmbConstant::SEW_TO || $data === EmbConstant::NEEDLE_AT) {
                if ($initColor) {
                    // Literal upstream try/except: index access is only
                    // evaluated when last_change is not None and
                    // thread_index != 0 (short-circuit), so the
                    // bounds guard must live inside that condition.
                    if ($lastChange !== null && $threadIndex !== 0) {
                        if (!isset($this->threadlist[$threadIndex - 1]) || !isset($this->threadlist[$threadIndex])) {
                            return; // Non-existent threads cannot double (Python IndexError path)
                        }
                        if ($this->threadlist[$threadIndex - 1]->equals($this->threadlist[$threadIndex])) {
                            array_splice($this->threadlist, $threadIndex, 1);
                            $this->stitches[$lastChange]->command = EmbConstant::STOP;
                        } else {
                            $threadIndex++;
                        }
                    } else {
                        $threadIndex++;
                    }
                    $initColor = false;
                }
            } elseif ($data === EmbConstant::COLOR_CHANGE || $data === EmbConstant::COLOR_BREAK || $data === EmbConstant::NEEDLE_SET) {
                $initColor = true;
                $lastChange = $position;
            }
        }
    }

    /**
     * Processes a pattern replacing any stop as a duplicate color, and
     * color_change or another specified thread_change_command.
     */
    public function interpolateStopAsDuplicateColor(int $threadChangeCommand = EmbConstant::COLOR_CHANGE): void
    {
        $threadIndex = 0;
        foreach ($this->stitches as $position => $stitch) {
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($data === EmbConstant::STITCH || $data === EmbConstant::SEW_TO || $data === EmbConstant::NEEDLE_AT) {
                continue;
            } elseif ($data === EmbConstant::COLOR_CHANGE || $data === EmbConstant::COLOR_BREAK || $data === EmbConstant::NEEDLE_SET) {
                $threadIndex++;
            } elseif ($data === EmbConstant::STOP) {
                if (!isset($this->threadlist[$threadIndex])) {
                    return; // There are no colors to duplicate
                }
                array_splice($this->threadlist, $threadIndex, 0, [$this->threadlist[$threadIndex]]);
                $this->stitches[$position]->command = $threadChangeCommand;
                $threadIndex++;
            }
        }
    }

    /**
     * Processes a pattern replacing jump-stop-jump/jump-stop-end sequences with FRAME_EJECT.
     */
    public function interpolateFrameEject(): void
    {
        $mode = 0;
        $stopX = null;
        $stopY = null;
        $sequenceStartPosition = null;
        $position = 0;
        $ie = count($this->stitches);
        while ($position < $ie) {
            $stitch = $this->stitches[$position];
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            if (
                $data === EmbConstant::STITCH
                || $data === EmbConstant::SEW_TO
                || $data === EmbConstant::NEEDLE_AT
                || $data === EmbConstant::COLOR_CHANGE
                || $data === EmbConstant::COLOR_BREAK
                || $data === EmbConstant::NEEDLE_SET
            ) {
                if ($mode === 3) {
                    array_splice($this->stitches, $sequenceStartPosition, $position - $sequenceStartPosition);
                    $position = $sequenceStartPosition;
                    array_splice($this->stitches, $position, 0, [new EmbStitch($stopX, $stopY, EmbConstant::FRAME_EJECT)]);
                    $ie = count($this->stitches);
                }
                $mode = 0;
            } elseif ($data === EmbConstant::JUMP) {
                if ($mode === 2) {
                    $mode = 3;
                }
                if ($mode === 0) {
                    $sequenceStartPosition = $position;
                    $mode = 1;
                }
            } elseif ($data === EmbConstant::STOP) {
                if ($mode === 1) {
                    $mode = 2;
                    $stopX = $stitch->x;
                    $stopY = $stitch->y;
                }
            }
            $position++;
        }
        if ($mode >= 2) { // Frame_eject at end.
            array_splice($this->stitches, $sequenceStartPosition, $position - $sequenceStartPosition);
            $position = $sequenceStartPosition;
            array_splice($this->stitches, $position, 0, [new EmbStitch($stopX, $stopY, EmbConstant::FRAME_EJECT)]);
        }
    }

    /**
     * Processes a pattern adding trims according to the given criteria.
     */
    public function interpolateTrims(?int $jumpsToRequireTrim = null, float|int|null $distanceToRequireTrim = null, bool $clipping = true): void
    {
        $i = -1;
        $ie = count($this->stitches) - 1;
        $x = 0;
        $y = 0;
        $jumpCount = 0;
        $jumpStart = 0;
        $jumpDx = 0;
        $jumpDy = 0;
        $jumping = false;
        $trimmed = true;
        while ($i < $ie) {
            $i++;
            $stitch = $this->stitches[$i];
            $dx = $stitch->x - $x;
            $dy = $stitch->y - $y;
            $x = $stitch->x;
            $y = $stitch->y;
            $command = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($command === EmbConstant::STITCH || $command === EmbConstant::SEQUIN_EJECT) {
                $trimmed = false;
                $jumping = false;
            } elseif ($command === EmbConstant::COLOR_CHANGE || $command === EmbConstant::NEEDLE_SET || $command === EmbConstant::TRIM) {
                $trimmed = true;
                $jumping = false;
            }
            if ($command === EmbConstant::JUMP) {
                if (!$jumping) {
                    $jumpDx = 0;
                    $jumpDy = 0;
                    $jumpCount = 0;
                    $jumpStart = $i;
                    $jumping = true;
                }
                $jumpCount++;
                $jumpDx += $dx;
                $jumpDy += $dy;
                if (!$trimmed) {
                    if (
                        $jumpCount === $jumpsToRequireTrim
                        || ($distanceToRequireTrim !== null && (abs($jumpDy) > $distanceToRequireTrim || abs($jumpDx) > $distanceToRequireTrim))
                    ) {
                        $this->trim(position: $jumpStart);
                        $jumpStart++; // We inserted a position, start jump has moved.
                        $i++;
                        $ie++;
                        $trimmed = true;
                    }
                }
                if ($clipping && $jumpDx == 0 && $jumpDy == 0) { // jump displacement is 0, clip trim command.
                    array_splice($this->stitches, $jumpStart, $i - $jumpStart + 1);
                    $i = $jumpStart - 1;
                    $ie = count($this->stitches) - 1;
                }
            }
        }
    }

    /**
     * Gets a processed pattern with untrimmed jumps merged and trims added
     * if merged jumps are beyond the given value. Expects core commands.
     */
    public function getPatternInterpolateTrim(int $jumpsToRequireTrim): self
    {
        $newPattern = new self();
        $i = -1;
        $ie = count($this->stitches) - 1;
        $count = 0;
        $trimmed = true;
        while ($i < $ie) {
            $i++;
            $stitch = $this->stitches[$i];
            $command = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($command === EmbConstant::STITCH || $command === EmbConstant::SEQUIN_EJECT) {
                $trimmed = false;
            } elseif ($command === EmbConstant::COLOR_CHANGE || $command === EmbConstant::NEEDLE_SET || $command === EmbConstant::TRIM) {
                $trimmed = true;
            }
            if ($trimmed || $command !== EmbConstant::JUMP) {
                $newPattern->addStitchAbsolute($stitch->command, $stitch->x, $stitch->y);
                continue;
            }
            while ($i < $ie && $command === EmbConstant::JUMP) {
                $i++;
                $stitch = $this->stitches[$i];
                // Masked (upstream reads the raw packed value here, so a
                // JUMP carrying thread/needle bits ended the run early).
                $command = $stitch->command & EmbConstant::COMMAND_MASK;
                $count++;
            }
            if ($command !== EmbConstant::JUMP) {
                $i--;
            }
            $stitch = $this->stitches[$i];
            if ($count >= $jumpsToRequireTrim) {
                $newPattern->trim();
            }
            $count = 0;
            $newPattern->addStitchAbsolute($stitch->command, $stitch->x, $stitch->y);
        }
        $newPattern->threadlist = [...$newPattern->threadlist, ...$this->threadlist];
        $newPattern->extras = [...$newPattern->extras, ...$this->extras];
        return $newPattern;
    }

    /**
     * Returns a pattern with each run of jumps merged into a single
     * STITCH_BREAK. (Upstream never resets its break flag, so only the
     * first jump run in the pattern survived; fixed here.)
     */
    public function getPatternMergeJumps(): self
    {
        $newPattern = new self();
        $i = -1;
        $ie = count($this->stitches) - 1;
        $stitchBreak = false;
        while ($i < $ie) {
            $i++;
            $stitch = $this->stitches[$i];
            $command = $stitch->command & EmbConstant::COMMAND_MASK;
            if ($command === EmbConstant::JUMP) {
                if ($stitchBreak) {
                    continue;
                }
                $newPattern->addCommand(EmbConstant::STITCH_BREAK);
                $stitchBreak = true;
                continue;
            }
            $stitchBreak = false; // reset: next jump run gets its own STITCH_BREAK
            $newPattern->addStitchAbsolute($stitch->command, $stitch->x, $stitch->y);
        }
        $newPattern->threadlist = [...$newPattern->threadlist, ...$this->threadlist];
        $newPattern->extras = [...$newPattern->extras, ...$this->extras];
        return $newPattern;
    }

    /**
     * Gets a stabilized version of the pattern (stitchblocks with breaks).
     */
    public function getStablePattern(): self
    {
        $stablePattern = new self();
        foreach ($this->getAsStitchblock() as $stitchblock) {
            $stablePattern->addStitchblock($stitchblock);
        }
        $stablePattern->extras = [...$stablePattern->extras, ...$this->extras];
        return $stablePattern;
    }

    /**
     * Encodes (normalizes) the pattern, typically for saving.
     *
     * @param array<string, mixed>|null $encodeSettings
     */
    public function getNormalizedPattern(?array $encodeSettings = null): self
    {
        $normalPattern = new self();
        $transcoder = new EmbEncoder($encodeSettings);
        $transcoder->transcode($this, $normalPattern);
        return $normalPattern;
    }

    /**
     * Appends an inline translation for all following commands.
     */
    public function appendTranslation(float|int $x, float|int $y): void
    {
        $this->addStitchRelative(EmbConstant::MATRIX_TRANSLATE, $x, $y);
    }

    // ------------------------------------------------------------------
    // Format registry and IO dispatch.
    // ------------------------------------------------------------------

    /**
     * Format registry, mirroring EmbPattern.supported_formats() upstream.
     * Each entry: description, extension, extensions, mimetype, category,
     * and optionally reader / writer class-strings, versions, metadata,
     * read_options / write_options.
     *
     * @return list<array<string, mixed>>
     */
    public static function supportedFormats(): array
    {
        return [
            ["description" => "Brother Embroidery Format", "extension" => "pec", "extensions" => ["pec"], "mimetype" => "application/x-pec", "category" => "embroidery", "reader" => PecReader::class, "writer" => PecWriter::class, "metadata" => ["name"]],
            ["description" => "Brother Embroidery Format", "extension" => "pes", "extensions" => ["pes"], "mimetype" => "application/x-pes", "category" => "embroidery", "reader" => PesReader::class, "writer" => PesWriter::class, "versions" => ["1", "6", "1t", "6t"], "metadata" => ["name", "author", "category", "keywords", "comments"]],
            ["description" => "Melco Expanded Embroidery Format", "extension" => "exp", "extensions" => ["exp"], "mimetype" => "application/x-exp", "category" => "embroidery", "reader" => ExpReader::class, "writer" => ExpWriter::class],
            ["description" => "Tajima Embroidery Format", "extension" => "dst", "extensions" => ["dst"], "mimetype" => "application/x-dst", "category" => "embroidery", "reader" => DstReader::class, "writer" => DstWriter::class, "read_options" => ["trim_distance" => [null, 3.0, 50.0], "trim_at" => [2, 3, 4, 5, 6, 7, 8], "clipping" => [true, false]], "write_options" => ["trim_at" => [2, 3, 4, 5, 6, 7, 8]], "versions" => ["default", "extended"], "metadata" => ["name", "author", "copyright"]],
            ["description" => "Janome Embroidery Format", "extension" => "jef", "extensions" => ["jef"], "mimetype" => "application/x-jef", "category" => "embroidery", "reader" => JefReader::class, "writer" => JefWriter::class, "read_options" => ["trim_distance" => [null, 3.0, 50.0], "trims" => [true, false], "trim_at" => [2, 3, 4, 5, 6, 7, 8], "clipping" => [true, false]], "write_options" => ["trims" => [true, false], "trim_at" => [2, 3, 4, 5, 6, 7, 8]]],
            ["description" => "Pfaff Embroidery Format", "extension" => "vp3", "extensions" => ["vp3"], "mimetype" => "application/x-vp3", "category" => "embroidery", "reader" => Vp3Reader::class, "writer" => Vp3Writer::class],
            ["description" => "Scalable Vector Graphics", "extension" => "svg", "extensions" => ["svg", "svgz"], "mimetype" => "image/svg+xml", "category" => "vector", "writer" => SvgWriter::class],
            ["description" => "Comma-separated values", "extension" => "csv", "extensions" => ["csv"], "mimetype" => "text/csv", "category" => "debug", "reader" => CsvReader::class, "writer" => CsvWriter::class, "versions" => ["default", "delta", "full"]],
            ["description" => "Singer Embroidery Format", "extension" => "xxx", "extensions" => ["xxx"], "mimetype" => "application/x-xxx", "category" => "embroidery", "reader" => XxxReader::class, "writer" => XxxWriter::class],
            ["description" => "Janome Embroidery Format", "extension" => "sew", "extensions" => ["sew"], "mimetype" => "application/x-sew", "category" => "embroidery", "reader" => SewReader::class],
            ["description" => "Barudan Embroidery Format", "extension" => "u01", "extensions" => ["u00", "u01", "u02"], "mimetype" => "application/x-u01", "category" => "embroidery", "reader" => U01Reader::class, "writer" => U01Writer::class],
            ["description" => "Husqvarna Viking Embroidery Format", "extension" => "shv", "extensions" => ["shv"], "mimetype" => "application/x-shv", "category" => "embroidery", "reader" => ShvReader::class],
            ["description" => "Toyota Embroidery Format", "extension" => "10o", "extensions" => ["10o"], "mimetype" => "application/x-10o", "category" => "embroidery", "reader" => A10oReader::class],
            ["description" => "Toyota Embroidery Format", "extension" => "100", "extensions" => ["100"], "mimetype" => "application/x-100", "category" => "embroidery", "reader" => A100Reader::class],
            ["description" => "Bits & Volts Embroidery Format", "extension" => "bro", "extensions" => ["bro"], "mimetype" => "application/x-Bro", "category" => "embroidery", "reader" => BroReader::class],
            ["description" => "Sunstar or Barudan Embroidery Format", "extension" => "dat", "extensions" => ["dat"], "mimetype" => "application/x-dat", "category" => "embroidery", "reader" => DatReader::class],
            ["description" => "Tajima(Barudan) Embroidery Format", "extension" => "dsb", "extensions" => ["dsb"], "mimetype" => "application/x-dsb", "category" => "embroidery", "reader" => DsbReader::class],
            ["description" => "ZSK USA Embroidery Format", "extension" => "dsz", "extensions" => ["dsz"], "mimetype" => "application/x-dsz", "category" => "embroidery", "reader" => DszReader::class],
            ["description" => "Elna Embroidery Format", "extension" => "emd", "extensions" => ["emd"], "mimetype" => "application/x-emd", "category" => "embroidery", "reader" => EmdReader::class],
            ["description" => "Eltac Embroidery Format", "extension" => "exy", "extensions" => ["e00", "e01", "e02"], "mimetype" => "application/x-exy", "category" => "embroidery", "reader" => ExyReader::class],
            ["description" => "Fortron Embroidery Format", "extension" => "fxy", "extensions" => ["f00", "f01", "f02"], "mimetype" => "application/x-fxy", "category" => "embroidery", "reader" => FxyReader::class],
            ["description" => "Gold Thread Embroidery Format", "extension" => "gt", "extensions" => ["gt"], "mimetype" => "application/x-exy", "category" => "embroidery", "reader" => GtReader::class],
            ["description" => "Inbro Embroidery Format", "extension" => "inb", "extensions" => ["inb"], "mimetype" => "application/x-inb", "category" => "embroidery", "reader" => InbReader::class],
            ["description" => "Tajima Embroidery Format", "extension" => "tbf", "extensions" => ["tbf"], "mimetype" => "application/x-tbf", "category" => "embroidery", "reader" => TbfReader::class, "writer" => TbfWriter::class],
            ["description" => "Pfaff Embroidery Format", "extension" => "ksm", "extensions" => ["ksm"], "mimetype" => "application/x-ksm", "category" => "embroidery", "reader" => KsmReader::class],
            ["description" => "Happy Embroidery Format", "extension" => "tap", "extensions" => ["tap"], "mimetype" => "application/x-tap", "category" => "embroidery", "reader" => TapReader::class],
            ["description" => "Pfaff Embroidery Format", "extension" => "spx", "extensions" => ["spx"], "mimetype" => "application/x-spx", "category" => "embroidery", "reader" => SpxReader::class],
            ["description" => "Data Stitch Embroidery Format", "extension" => "stx", "extensions" => ["stx"], "mimetype" => "application/x-stx", "category" => "embroidery", "reader" => StxReader::class],
            ["description" => "Brother Embroidery Format", "extension" => "phb", "extensions" => ["phb"], "mimetype" => "application/x-phb", "category" => "embroidery", "reader" => PhbReader::class],
            ["description" => "Brother Embroidery Format", "extension" => "phc", "extensions" => ["phc"], "mimetype" => "application/x-phc", "category" => "embroidery", "reader" => PhcReader::class],
            ["description" => "Ameco Embroidery Format", "extension" => "new", "extensions" => ["new"], "mimetype" => "application/x-new", "category" => "embroidery", "reader" => NewReader::class],
            ["description" => "Pfaff Embroidery Format", "extension" => "max", "extensions" => ["max"], "mimetype" => "application/x-max", "category" => "embroidery", "reader" => MaxReader::class],
            ["description" => "Mitsubishi Embroidery Format", "extension" => "mit", "extensions" => ["mit"], "mimetype" => "application/x-mit", "category" => "embroidery", "reader" => MitReader::class],
            ["description" => "Pfaff Embroidery Format", "extension" => "pcd", "extensions" => ["pcd"], "mimetype" => "application/x-pcd", "category" => "embroidery", "reader" => PcdReader::class],
            ["description" => "Pfaff Embroidery Format", "extension" => "pcq", "extensions" => ["pcq"], "mimetype" => "application/x-pcq", "category" => "embroidery", "reader" => PcqReader::class],
            ["description" => "Pfaff Embroidery Format", "extension" => "pcm", "extensions" => ["pcm"], "mimetype" => "application/x-pcm", "category" => "embroidery", "reader" => PcmReader::class],
            ["description" => "Pfaff Embroidery Format", "extension" => "pcs", "extensions" => ["pcs"], "mimetype" => "application/x-pcs", "category" => "embroidery", "reader" => PcsReader::class],
            ["description" => "Janome Embroidery Format", "extension" => "jpx", "extensions" => ["jpx"], "mimetype" => "application/x-jpx", "category" => "embroidery", "reader" => JpxReader::class],
            ["description" => "Gunold Embroidery Format", "extension" => "stc", "extensions" => ["stc"], "mimetype" => "application/x-stc", "category" => "embroidery", "reader" => StcReader::class],
            ["description" => "Zeng Hsing Embroidery Format", "extension" => "zhs", "extensions" => ["zhs"], "mimetype" => "application/x-zhs", "category" => "embroidery", "reader" => ZhsReader::class],
            ["description" => "ZSK TC Embroidery Format", "extension" => "zxy", "extensions" => ["z00", "z01", "z02"], "mimetype" => "application/x-zxy", "category" => "embroidery", "reader" => ZxyReader::class],
            ["description" => "Brother Stitch Format", "extension" => "pmv", "extensions" => ["pmv"], "mimetype" => "application/x-pmv", "category" => "stitch", "reader" => PmvReader::class, "writer" => PmvWriter::class],
            ["description" => "PNG Format, Portable Network Graphics", "extension" => "png", "extensions" => ["png"], "mimetype" => "image/png", "category" => "image", "writer" => PngWriter::class, "write_options" => ["background" => [0x000000, 0xFFFFFF], "linewidth" => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]]],
            ["description" => "txt Format, Text File", "extension" => "txt", "extensions" => ["txt"], "mimetype" => "text/plain", "category" => "debug", "writer" => TxtWriter::class, "versions" => ["default", "embroidermodder"]],
            ["description" => "gcode Format, Text File", "extension" => "gcode", "extensions" => ["gcode", "g-code", "ngc", "nc", ".g"], "mimetype" => "text/plain", "category" => "embroidery", "reader" => GcodeReader::class, "writer" => GcodeWriter::class, "write_options" => ["stitch_z_travel" => [5.0, 10.0]]],
            ["description" => "Husqvarna Embroidery Format", "extension" => "hus", "extensions" => ["hus"], "mimetype" => "application/x-hus", "category" => "embroidery", "reader" => HusReader::class, "writer" => HusWriter::class],
            ["description" => "Bernina Embroidery Format", "extension" => "art", "extensions" => ["art", "art42", "art50", "art60", "art70", "art80", "art90"], "mimetype" => "application/x-art", "category" => "embroidery", "reader" => ArtReader::class],
            ["description" => "Edr Color Format", "extension" => "edr", "extensions" => ["edr"], "mimetype" => "application/x-edr", "category" => "color", "reader" => EdrReader::class, "writer" => EdrWriter::class],
            ["description" => "Col Color Format", "extension" => "col", "extensions" => ["col"], "mimetype" => "application/x-col", "category" => "color", "reader" => ColReader::class, "writer" => ColWriter::class],
            ["description" => "Inf Color Format", "extension" => "inf", "extensions" => ["inf"], "mimetype" => "application/x-inf", "category" => "color", "reader" => InfReader::class, "writer" => InfWriter::class],
            ["description" => "Json Export", "extension" => "json", "extensions" => ["json"], "mimetype" => "application/json", "category" => "debug", "reader" => JsonReader::class, "writer" => JsonWriter::class],
        ];
    }

    public static function getExtensionByFilename(string $filename): string
    {
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        return $ext === null ? '' : $ext;
    }

    /**
     * Reads a fileobject/stream or filename with the given reader class.
     *
     * @param class-string|null $reader
     * @param string|resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function readEmbroidery(?string $reader, mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        if ($reader === null) {
            return null;
        }
        $pattern ??= new self();
        if (is_string($f)) {
            $textMode = self::writerConstant($reader, 'READ_FILE_IN_TEXT_MODE', false);
            $stream = @fopen($f, $textMode ? 'r' : 'rb');
            if ($stream === false) {
                throw new RuntimeException("Could not open '{$f}' for reading");
            }
            try {
                $reader::read($stream, $pattern, $settings);
            } finally {
                fclose($stream);
            }
        } else {
            $reader::read($f, $pattern, $settings);
        }
        return $pattern;
    }

    public static function readDst(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(DstReader::class, $f, $settings, $pattern);
    }

    public static function readPec(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(PecReader::class, $f, $settings, $pattern);
    }

    public static function readPes(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(PesReader::class, $f, $settings, $pattern);
    }

    public static function readExp(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(ExpReader::class, $f, $settings, $pattern);
    }

    public static function readVp3(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(Vp3Reader::class, $f, $settings, $pattern);
    }

    public static function readJef(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(JefReader::class, $f, $settings, $pattern);
    }

    public static function readU01(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(U01Reader::class, $f, $settings, $pattern);
    }

    public static function readCsv(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(CsvReader::class, $f, $settings, $pattern);
    }

    public static function readJson(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(JsonReader::class, $f, $settings, $pattern);
    }

    public static function readGcode(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(GcodeReader::class, $f, $settings, $pattern);
    }

    public static function readXxx(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(XxxReader::class, $f, $settings, $pattern);
    }

    public static function readTbf(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(TbfReader::class, $f, $settings, $pattern);
    }

    public static function readHus(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(HusReader::class, $f, $settings, $pattern);
    }

    public static function readArt(mixed $f, ?array $settings = null, ?self $pattern = null): ?self
    {
        return self::readEmbroidery(ArtReader::class, $f, $settings, $pattern);
    }

    /**
     * Whether $extension matches a registry entry's primary extension
     * or any of its declared aliases (e.g. u00/u02 for u01, e01 for exy,
     * nc/g-code for gcode, art80 for art). Upstream dispatch only ever
     * matched the primary extension, so alias files silently returned
     * null; matching aliases is the documented registry behaviour.
     *
     * @param array<string, mixed> $fileType
     */
    public static function extensionMatches(array $fileType, string $extension): bool
    {
        $extension = ltrim(strtolower($extension), '.');
        if (ltrim(strtolower((string) $fileType["extension"]), '.') === $extension) {
            return true;
        }
        foreach (($fileType["extensions"] ?? []) as $alias) {
            if (ltrim(strtolower((string) $alias), '.') === $extension) {
                return true;
            }
        }
        return false;
    }

    /**
     * Reads by filename extension (primary extension or declared alias).
     *
     * @param array<string, mixed>|null $settings
     */
    public static function staticRead(string $filename, ?array $settings = null, ?self $pattern = null): ?self
    {
        $extension = strtolower(self::getExtensionByFilename($filename));
        foreach (self::supportedFormats() as $fileType) {
            if (!self::extensionMatches($fileType, $extension)) {
                continue;
            }
            $reader = $fileType["reader"] ?? null;
            return self::readEmbroidery($reader, $filename, $settings, $pattern);
        }
        return null;
    }

    /**
     * Writes a pattern via the given writer class, applying the encoder
     * with per-writer defaults (mirrors Python write_embroidery).
     *
     * @param class-string $writer
     * @param string|resource $stream
     * @param array<string, mixed>|null $settings
     */
    public static function writeEmbroidery(string $writer, self $pattern, mixed $stream, ?array $settings = null): void
    {
        if ($settings === null) {
            $settings = [];
        } else {
            $settings = [...$settings];
        }
        $encode = self::writerConstant($writer, 'ENCODE', true);
        if (array_key_exists("encode", $settings) ? $settings["encode"] : $encode) {
            if (!array_key_exists("max_jump", $settings)) {
                $v = self::writerConstant($writer, 'MAX_JUMP_DISTANCE', null);
                if ($v !== null) {
                    $settings["max_jump"] = $v;
                }
            }
            if (!array_key_exists("max_stitch", $settings)) {
                $v = self::writerConstant($writer, 'MAX_STITCH_DISTANCE', null);
                if ($v !== null) {
                    $settings["max_stitch"] = $v;
                }
            }
            if (!array_key_exists("full_jump", $settings)) {
                $v = self::writerConstant($writer, 'FULL_JUMP', null);
                if ($v !== null) {
                    $settings["full_jump"] = $v;
                }
            }
            if (!array_key_exists("round", $settings)) {
                $v = self::writerConstant($writer, 'ROUND', null);
                if ($v !== null) {
                    $settings["round"] = $v;
                }
            }
            if (!array_key_exists("writes_speeds", $settings)) {
                $v = self::writerConstant($writer, 'WRITES_SPEEDS', null);
                if ($v !== null) {
                    $settings["writes_speeds"] = $v;
                }
            }
            if (!array_key_exists("sequin_contingency", $settings)) {
                $v = self::writerConstant($writer, 'SEQUIN_CONTINGENCY', null);
                if ($v !== null) {
                    $settings["sequin_contingency"] = $v;
                }
            }
            if (!array_key_exists("thread_change_command", $settings)) {
                $v = self::writerConstant($writer, 'THREAD_CHANGE_COMMAND', null);
                if ($v !== null) {
                    $settings["thread_change_command"] = $v;
                }
            }
            if (!array_key_exists("explicit_trim", $settings)) {
                $v = self::writerConstant($writer, 'EXPLICIT_TRIM', null);
                if ($v !== null) {
                    $settings["explicit_trim"] = $v;
                }
            }
            if (!array_key_exists("translate", $settings)) {
                $v = self::writerConstant($writer, 'TRANSLATE', null);
                if ($v !== null) {
                    $settings["translate"] = $v;
                }
            }
            if (!array_key_exists("scale", $settings)) {
                $v = self::writerConstant($writer, 'SCALE', null);
                if ($v !== null) {
                    $settings["scale"] = $v;
                }
            }
            if (!array_key_exists("rotate", $settings)) {
                $v = self::writerConstant($writer, 'ROTATE', null);
                if ($v !== null) {
                    $settings["rotate"] = $v;
                }
            }
            $pattern = $pattern->getNormalizedPattern($settings);
        }

        if (is_string($stream)) {
            $textMode = (bool) self::writerConstant($writer, 'WRITE_FILE_IN_TEXT_MODE', false);
            $fh = @fopen($stream, $textMode ? 'wb' : 'wb');
            if ($fh === false) {
                throw new RuntimeException("Could not open '{$stream}' for writing");
            }
            try {
                $writer::write($pattern, $fh, $settings);
            } finally {
                fclose($fh);
            }
        } else {
            $writer::write($pattern, $stream, $settings);
        }
    }

    private static function writerConstant(string $writer, string $name, mixed $default): mixed
    {
        $key = "{$writer}::{$name}";
        if (defined($key)) {
            return constant($key);
        }
        return $default;
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeDst(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(DstWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writePec(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(PecWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writePes(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(PesWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeExp(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(ExpWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeVp3(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(Vp3Writer::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeJef(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(JefWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeU01(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(U01Writer::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeCsv(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(CsvWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeJson(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(JsonWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeTxt(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(TxtWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeGcode(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(GcodeWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeXxx(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(XxxWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeTbf(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(TbfWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeSvg(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(SvgWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writePng(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(PngWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writePmv(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(PmvWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeCol(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(ColWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeEdr(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(EdrWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeInf(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(InfWriter::class, $pattern, $stream, $settings);
    }

    /** @param string|resource $stream @param array<string, mixed>|null $settings */
    public static function writeHus(self $pattern, mixed $stream, ?array $settings = null): void
    {
        self::writeEmbroidery(HusWriter::class, $pattern, $stream, $settings);
    }

    /** @param array<string, mixed>|null $settings */
    public static function staticWrite(self $pattern, string $filename, ?array $settings = null): void
    {
        $extension = strtolower(self::getExtensionByFilename($filename));
        $matched = null;
        foreach (self::supportedFormats() as $fileType) {
            if (self::extensionMatches($fileType, $extension)) {
                $matched = $fileType;
                break;
            }
        }
        if ($matched === null) {
            throw new RuntimeException("File extension '{$extension}' is not supported for writing");
        }
        $writer = $matched["writer"] ?? null;
        if ($writer === null) {
            throw new RuntimeException("Format '{$extension}' does not support writing");
        }
        self::writeEmbroidery($writer, $pattern, $filename, $settings);
    }

    /**
     * @param array<string, mixed>|null $settings
     */
    public static function convert(string $filenameFrom, string $filenameTo, ?array $settings = null): void
    {
        $pattern = self::staticRead($filenameFrom, $settings);
        if ($pattern === null) {
            return;
        }
        self::staticWrite($pattern, $filenameTo, $settings);
    }

    public static function isStr(mixed $obj): bool
    {
        return is_string($obj);
    }
}
