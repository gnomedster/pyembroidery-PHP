<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Emulates CPython 3.12 set iteration order for EmbThread elements
 * (hash = color & 0xFFFFFF, equality = EmbThread::equals()).
 *
 * Upstream relies on `set(threadlist)` ordering in exactly two places:
 * EmbThread.build_unique_palette() (PEC palette assignment) and
 * EmbPattern.get_unique_threadlist(). CPython's order is determined by
 * its open-addressing hash table (hybrid linear probing with
 * LINEAR_PROBES=9 followed by perturb jumps, growth at fill*5 >= mask*3,
 * reinsertion in slot order), implemented in Objects/setobject.c.
 * This class reproduces that algorithm faithfully so palette byte
 * output matches CPython builds, rather than depending on PHP array order.
 */
final class PythonSet
{
    private const int LINEAR_PROBES = 9;
    private const int PERTURB_SHIFT = 5;
    private const int MINSIZE = 8;

    /**
     * Returns unique threads (by hash+equals, first occurrence wins)
     * in the order CPython's `set($threads)` would iterate them.
     *
     * @param iterable<EmbThread> $threads
     * @return list<EmbThread>
     */
    public static function uniqueThreadsInSetOrder(iterable $threads): array
    {
        $size = self::MINSIZE;
        /** @var list<?EmbThread> $table */
        $table = array_fill(0, $size, null);
        $fill = 0;
        $used = 0;

        foreach ($threads as $thread) {
            $hash = $thread->hashCode();
            $slot = self::findSlotForAdd($table, $thread, $hash);
            if ($slot < 0) {
                continue; // already present
            }
            $table[$slot] = $thread;
            $fill++;
            $used++;
            $mask = count($table) - 1;
            if (!($fill * 5 < $mask * 3)) {
                $minused = $used > 50000 ? $used * 2 : $used * 4;
                $table = self::resize($table, $minused);
                $fill = $used;
            }
        }

        $result = [];
        foreach ($table as $entry) {
            if ($entry !== null) {
                $result[] = $entry;
            }
        }
        return $result;
    }

    /**
     * Emulates set_add_entry probing (without dummy entries, which never
     * occur here). Returns the slot index to insert at, or -1 if an equal
     * element (same hash and equals()) is already present.
     *
     * @param list<?EmbThread> $table
     */
    private static function findSlotForAdd(array $table, EmbThread $thread, int $hash): int
    {
        $mask = count($table) - 1;
        $perturb = $hash;
        $i = $hash & $mask;
        while (true) {
            $probes = ($i + self::LINEAR_PROBES <= $mask) ? self::LINEAR_PROBES : 0;
            $idx = $i;
            while (true) {
                if ($idx > $mask || $table[$idx] === null) {
                    return $idx <= $mask ? $idx : self::findSlotForAddFallback($table, $thread, $hash, $i, $perturb);
                }
                $existing = $table[$idx];
                if ($existing->hashCode() === $hash && $existing->equals($thread)) {
                    return -1;
                }
                $idx++;
                $probes--;
                if ($probes < 0) {
                    break;
                }
            }
            $perturb >>= self::PERTURB_SHIFT;
            $i = ($i * 5 + 1 + $perturb) & $mask;
        }
    }

    /**
     * Defensive fallback if linear scan runs off the end (cannot happen
     * when i + LINEAR_PROBES <= mask guarded the scan window, but keep
     * probing well-defined).
     *
     * @param list<?EmbThread> $table
     */
    private static function findSlotForAddFallback(array $table, EmbThread $thread, int $hash, int $i, int $perturb): int
    {
        // Continue with perturb jumps from the current base index.
        $mask = count($table) - 1;
        while (true) {
            $perturb >>= self::PERTURB_SHIFT;
            $i = ($i * 5 + 1 + $perturb) & $mask;
            if ($table[$i] === null) {
                return $i;
            }
            if ($table[$i]->hashCode() === $hash && $table[$i]->equals($thread)) {
                return -1;
            }
            $i = ($i + 1) & $mask;
            if ($table[$i] === null) {
                return $i;
            }
        }
    }

    /**
     * Emulates set_table_resize with set_insert_clean reinsertion.
     *
     * @param list<?EmbThread> $oldTable
     * @return list<?EmbThread>
     */
    private static function resize(array $oldTable, int $minused): array
    {
        $newSize = self::MINSIZE;
        while ($newSize <= $minused) {
            $newSize <<= 1;
        }
        $newTable = array_fill(0, $newSize, null);
        foreach ($oldTable as $entry) {
            if ($entry !== null) {
                self::insertClean($newTable, $entry, $entry->hashCode());
            }
        }
        return $newTable;
    }

    /**
     * Emulates set_insert_clean (element known absent).
     *
     * @param list<?EmbThread> $table
     */
    private static function insertClean(array &$table, EmbThread $thread, int $hash): void
    {
        $mask = count($table) - 1;
        $perturb = $hash;
        $i = $hash & $mask;
        while (true) {
            if ($table[$i] === null) {
                $table[$i] = $thread;
                return;
            }
            if ($i + self::LINEAR_PROBES <= $mask) {
                for ($j = 0; $j < self::LINEAR_PROBES; $j++) {
                    $idx = $i + 1 + $j;
                    if ($table[$idx] === null) {
                        $table[$idx] = $thread;
                        return;
                    }
                }
            }
            $perturb >>= self::PERTURB_SHIFT;
            $i = ($i * 5 + 1 + $perturb) & $mask;
        }
    }
}
