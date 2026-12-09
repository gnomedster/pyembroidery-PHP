<?php

declare(strict_types=1);

namespace PyEmbroidery;

use Generator;

/**
 * Port of pyembroidery/EmbEncoder.py (class Transcoder upstream).
 *
 * The encoder converts middle-level commands in a pattern into a
 * low-level, format-friendly command sequence without modifying the
 * source pattern. Writers invoke it with format-specific settings
 * (max_stitch, max_jump, full_jump, sequin contingency, ...).
 */
class EmbEncoder
{
    public float|int $maxStitch;
    public float|int $maxJump;
    public bool $fullJump;
    public bool $round;
    public int $needleCount;
    public int $threadChangeCommand;
    public int $sequinContingency;
    public bool $writesSpeeds;
    public bool $explicitTrim;
    public int $tieOnContingency;
    public int $tieOffContingency;
    public int $longStitchContingency;
    public EmbMatrix $matrix;

    public ?EmbPattern $sourcePattern = null;
    public ?EmbPattern $destinationPattern = null;
    public int $position = 0;
    public int $orderIndex = -1;
    /** @var array<int, array{0:?int,1:?int,2:?int,3:?EmbThread}> */
    public array $changeSequence = [];
    public ?EmbStitch $stitch = null;
    public bool $stateTrimmed = true;
    public bool $stateSequinMode = false;
    public bool $stateJumping = false;
    public float|int $needleX = 0;
    public float|int $needleY = 0;
    public int $highFlags = 0;

    /**
     * @param array<string, mixed>|null $settings
     */
    /** @var array<string, mixed> constructor-derived defaults, restored per transcode() */
    private array $initialState = [];

    public function __construct(?array $settings = null)
    {
        $settings ??= [];
        // Settings arrive from userland/JSON and may be scalars of the
        // "wrong" type ("1", 5.0, true). Python coerces by truthiness/
        // comparison; normalize here instead of TypeErroring on the
        // typed properties (notably tie_on/tie_off accept booleans).
        $toNumber = static function (mixed $v, float|int $default): float|int {
            return is_numeric($v) ? $v + 0 : $default;
        };
        $this->maxStitch = array_key_exists("max_stitch", $settings)
            ? $toNumber($settings["max_stitch"], INF) : INF;
        $this->maxJump = array_key_exists("max_jump", $settings)
            ? $toNumber($settings["max_jump"], INF) : INF;
        $this->fullJump = (bool) ($settings["full_jump"] ?? false);
        $this->round = (bool) ($settings["round"] ?? false);
        $this->needleCount = (int) ($settings["needle_count"] ?? 5);
        $this->threadChangeCommand = (int) ($settings["thread_change_command"] ?? EmbConstant::COLOR_CHANGE);
        if ($this->needleCount <= 1 && $this->threadChangeCommand === EmbConstant::NEEDLE_SET) {
            $this->threadChangeCommand = EmbConstant::STOP;
        }
        $stripSequins = (bool) ($settings["strip_sequins"] ?? true);
        // deprecated, use sequin_contingency.
        if ($stripSequins) {
            $this->sequinContingency = EmbConstant::CONTINGENCY_SEQUIN_JUMP;
        } else {
            $this->sequinContingency = EmbConstant::CONTINGENCY_SEQUIN_UTILIZE;
        }
        if (array_key_exists("sequin_contingency", $settings)) {
            $this->sequinContingency = (int) $settings["sequin_contingency"];
        }

        $this->writesSpeeds = (bool) ($settings["writes_speeds"] ?? true);
        $this->explicitTrim = (bool) ($settings["explicit_trim"] ?? false);

        $tieOn = $settings["tie_on"] ?? EmbConstant::CONTINGENCY_TIE_ON_NONE;
        $this->tieOnContingency = ($tieOn === true || $tieOn === 1)
            ? EmbConstant::CONTINGENCY_TIE_ON_THREE_SMALL
            : ((int) $tieOn);

        $tieOff = $settings["tie_off"] ?? EmbConstant::CONTINGENCY_TIE_OFF_NONE;
        $this->tieOffContingency = ($tieOff === true || $tieOff === 1)
            ? EmbConstant::CONTINGENCY_TIE_OFF_THREE_SMALL
            : ((int) $tieOff);

        $this->longStitchContingency = (int) ($settings["long_stitch_contingency"] ?? EmbConstant::CONTINGENCY_LONG_STITCH_JUMP_NEEDLE);

        $this->matrix = new EmbMatrix();
        $translate = $settings["translate"] ?? null;
        if ($translate !== null) {
            if (is_array($translate) && isset($translate[0], $translate[1])) {
                $this->matrix->postTranslate($translate[0], $translate[1]);
            } elseif (is_object($translate) && isset($translate->x, $translate->y)) {
                $this->matrix->postTranslate($translate->x, $translate->y);
            }
        }
        $scale = $settings["scale"] ?? null;
        if ($scale !== null) {
            if (is_array($scale) && isset($scale[0], $scale[1])) {
                $this->matrix->postScale($scale[0], $scale[1]);
            } elseif (is_object($scale) && isset($scale->x, $scale->y)) {
                $this->matrix->postScale($scale->x, $scale->y);
            } elseif (is_numeric($scale)) {
                $this->matrix->postScale($scale, $scale);
            }
        }
        $rotate = $settings["rotate"] ?? null;
        if ($rotate !== null) {
            $this->matrix->postRotate($rotate);
        }

        $this->initialState = $this->snapshotState();
    }

    /** @return array<string, mixed> */
    private function snapshotState(): array
    {
        return [
            "maxStitch" => $this->maxStitch,
            "maxJump" => $this->maxJump,
            "fullJump" => $this->fullJump,
            "round" => $this->round,
            "needleCount" => $this->needleCount,
            "threadChangeCommand" => $this->threadChangeCommand,
            "sequinContingency" => $this->sequinContingency,
            "writesSpeeds" => $this->writesSpeeds,
            "explicitTrim" => $this->explicitTrim,
            "tieOnContingency" => $this->tieOnContingency,
            "tieOffContingency" => $this->tieOffContingency,
            "longStitchContingency" => $this->longStitchContingency,
            "matrix" => [...$this->matrix->m],
        ];
    }

    /**
     * Restores constructor-derived defaults and clears run state, so a
     * reused encoder does not leak inline-matrix shifts, OPTION_*
     * changes or sequin-mode state from a previous transcode().
     */
    private function resetRunState(): void
    {
        if ($this->initialState === []) {
            return;
        }
        $s = $this->initialState;
        $this->maxStitch = $s["maxStitch"];
        $this->maxJump = $s["maxJump"];
        $this->fullJump = $s["fullJump"];
        $this->round = $s["round"];
        $this->needleCount = $s["needleCount"];
        $this->threadChangeCommand = $s["threadChangeCommand"];
        $this->sequinContingency = $s["sequinContingency"];
        $this->writesSpeeds = $s["writesSpeeds"];
        $this->explicitTrim = $s["explicitTrim"];
        $this->tieOnContingency = $s["tieOnContingency"];
        $this->tieOffContingency = $s["tieOffContingency"];
        $this->longStitchContingency = $s["longStitchContingency"];
        $this->matrix = new EmbMatrix([...$s["matrix"]]);
        $this->position = 0;
        $this->orderIndex = -1;
        $this->changeSequence = [];
        $this->stitch = null;
        $this->stateTrimmed = true;
        $this->stateSequinMode = false;
        $this->stateJumping = false;
        $this->needleX = 0;
        $this->needleY = 0;
        $this->highFlags = 0;
    }

    public function transcode(EmbPattern $sourcePattern, EmbPattern $destinationPattern): EmbPattern
    {
        if ($sourcePattern === $destinationPattern) {
            // both objects are same. Source is copy, destination is cleared.
            $sourcePattern = $destinationPattern->copy();
            $destinationPattern->clear();
        }
        $this->resetRunState();
        $this->sourcePattern = $sourcePattern;
        $this->destinationPattern = $destinationPattern;
        $this->transcodeMetadata();
        $this->transcodeMain();
        return $destinationPattern;
    }

    public function transcodeMetadata(): void
    {
        /** Transcodes metadata, (just moves) */
        $this->destinationPattern->extras = [...$this->destinationPattern->extras, ...$this->sourcePattern->extras];
    }

    /**
     * Generates thread-change sequence events.
     *
     * @return Generator<int, array{0:int,1:?int,2:?int,3:?int,4:?int}>
     */
    public function getAsThreadChangeSequenceEvents(): Generator
    {
        $currentIndex = 0;
        foreach ($this->sourcePattern->stitches as $stitch) {
            [$flags, $thread, $needle, $order] = EmbFunctions::decodeEmbroideryCommand($stitch->command);
            if ($currentIndex === 0) {
                if (
                    $flags === EmbConstant::STITCH
                    || $flags === EmbConstant::SEW_TO
                    || $flags === EmbConstant::NEEDLE_AT
                    || $flags === EmbConstant::SEQUIN_EJECT
                ) {
                    $currentIndex = 1;
                }
            }
            if ($flags === EmbConstant::SET_CHANGE_SEQUENCE) {
                yield [$flags, $thread, $needle, $order, null];
            } elseif ($flags === EmbConstant::NEEDLE_SET || $flags === EmbConstant::COLOR_CHANGE || $flags === EmbConstant::COLOR_BREAK) {
                yield [$flags, $thread, $needle, $order, $currentIndex];
                $currentIndex++;
            }
        }
    }

    /**
     * Builds a change sequence to plan out all the color changes for the file.
     *
     * @return array<int, array{0:?int,1:?int,2:?int,3:?EmbThread}>
     */
    public function buildThreadChangeSequence(): array
    {
        $changeSequence = [];
        $lookaheadIndex = 0;
        $changeSequence[0] = [null, null, null, null];
        foreach ($this->getAsThreadChangeSequenceEvents() as [$flags, $thread, $needle, $order, $currentIndex]) {
            if ($flags === EmbConstant::SET_CHANGE_SEQUENCE) {
                if ($order === null) {
                    if (!isset($changeSequence[$lookaheadIndex])) {
                        $changeSequence[$lookaheadIndex] = [null, null, null, null];
                    }
                    $current = &$changeSequence[$lookaheadIndex];
                    $lookaheadIndex++;
                } else {
                    if (!isset($changeSequence[$order])) {
                        $changeSequence[$order] = [null, null, null, null];
                    }
                    $current = &$changeSequence[$order];
                }
            } else {
                if (!isset($changeSequence[$currentIndex])) {
                    $changeSequence[$currentIndex] = [null, null, null, null];
                }
                $current = &$changeSequence[$currentIndex];
                if ($currentIndex >= $lookaheadIndex) {
                    $lookaheadIndex = $currentIndex + 1;
                }
            }
            if ($flags === EmbConstant::COLOR_CHANGE || $flags === EmbConstant::NEEDLE_SET) {
                $current[0] = $flags;
            }
            if ($thread !== null) {
                $current[1] = $thread;
                $current[3] = $this->sourcePattern->getThreadOrFiller($thread);
            }
            if ($needle !== null) {
                $current[2] = $needle;
            }
            unset($current);
        }
        // Repeated threads without explicit values in the commands are
        // handled by the sequential assignment below: each change
        // sequence entry without a thread index takes the next
        // threadlist index, so repeats in the threadlist stay distinct
        // entries in the output threadlist.

        $needleLimit = $this->needleCount;
        $threadIndex = 0;
        $needleIndex = 1;
        foreach ($changeSequence as $order => $s) {
            if ($s[0] === null) {
                $changeSequence[$order][0] = $this->threadChangeCommand;
            }
            if ($s[1] === null) {
                $changeSequence[$order][1] = $threadIndex;
                $threadIndex++;
            }
            if ($s[2] === null) {
                $changeSequence[$order][2] = $needleIndex;
                if ($changeSequence[$order][2] > $needleLimit) {
                    $changeSequence[$order][2] = (($changeSequence[$order][2] - 1) % $needleLimit) + 1;
                }
                $needleIndex++;
            }
            if ($s[3] === null) {
                $changeSequence[$order][3] = $this->sourcePattern->getThreadOrFiller($changeSequence[$order][1]);
            }
        }
        return $changeSequence;
    }

    /**
     * Transcodes stitches. Converts middle-level commands and potentially
     * incompatible commands into format friendly low level commands.
     */
    public function transcodeMain(): void
    {
        $source = $this->sourcePattern->stitches;
        $this->stateTrimmed = true;
        $this->needleX = 0;
        $this->needleY = 0;
        $this->position = 0;
        $this->orderIndex = -1;
        $this->changeSequence = $this->buildThreadChangeSequence();
        if ($this->threadChangeCommand === EmbConstant::NEEDLE_SET) {
            $this->destinationPattern->threadlist = [...$this->destinationPattern->threadlist, ...$this->sourcePattern->threadlist];
        }

        $flags = EmbConstant::NO_COMMAND;
        foreach ($source as $this->position => $this->stitch) {
            $p = $this->matrix->pointInMatrixSpace($this->stitch);
            $x = $p[0];
            $y = $p[1];
            if ($this->round) {
                // Python round() is half-to-even.
                $x = round($x, 0, PHP_ROUND_HALF_EVEN);
                $y = round($y, 0, PHP_ROUND_HALF_EVEN);
            }
            $flags = $this->stitch->command & EmbConstant::COMMAND_MASK;
            $this->highFlags = $this->stitch->command & EmbConstant::FLAGS_MASK;

            if ($flags === EmbConstant::NO_COMMAND) {
                continue;
            } elseif ($flags === EmbConstant::STITCH) {
                if ($this->stateTrimmed) {
                    $this->declareNotTrimmed();
                    $this->jumpToWithinStitchrange($x, $y);
                    $this->stitchAt($x, $y);
                    $this->tieOn();
                } elseif ($this->stateJumping) {
                    $this->needleTo($x, $y);
                    $this->stateJumping = false;
                } else {
                    $this->stitchWithContingency($x, $y);
                }
            } elseif ($flags === EmbConstant::NEEDLE_AT) {
                if ($this->stateTrimmed) {
                    $this->declareNotTrimmed();
                    $this->jumpToWithinStitchrange($x, $y);
                    $this->stitchAt($x, $y);
                    $this->tieOn();
                } elseif ($this->stateJumping) {
                    $this->needleTo($x, $y);
                    $this->stateJumping = false;
                } else {
                    $this->needleTo($x, $y);
                }
            } elseif ($flags === EmbConstant::SEW_TO) {
                if ($this->stateTrimmed) {
                    $this->declareNotTrimmed();
                    $this->jumpToWithinStitchrange($x, $y);
                    $this->stitchAt($x, $y);
                    $this->tieOn();
                } elseif ($this->stateJumping) {
                    $this->needleTo($x, $y);
                    $this->stateJumping = false;
                } else {
                    $this->sewTo($x, $y);
                }
            }
            // Middle Level Commands.
            elseif ($flags === EmbConstant::STITCH_BREAK) {
                $this->stateJumping = true;
            } elseif ($flags === EmbConstant::FRAME_EJECT) {
                $this->tieOffAndTrimIfNeeded();
                $this->jumpTo($x, $y);
                $this->stopHere();
            } elseif ($flags === EmbConstant::SEQUENCE_BREAK) {
                $this->tieOffAndTrimIfNeeded();
            } elseif ($flags === EmbConstant::COLOR_BREAK) {
                $this->colorBreak();
            } elseif ($flags === EmbConstant::TIE_OFF) {
                $this->tieOff();
            } elseif ($flags === EmbConstant::TIE_ON) {
                $this->tieOn();
            }
            // Core Commands.
            elseif ($flags === EmbConstant::TRIM) {
                $this->tieOffAndTrimIfNeeded();
            } elseif ($flags === EmbConstant::JUMP) {
                if (!$this->stateJumping) {
                    $this->jumpTo($x, $y);
                }
            } elseif ($flags === EmbConstant::SEQUIN_MODE) {
                $this->toggleSequins();
            } elseif ($flags === EmbConstant::SEQUIN_EJECT) {
                if ($this->stateTrimmed) {
                    $this->declareNotTrimmed();
                    $this->jumpToWithinStitchrange($x, $y);
                    $this->stitchAt($x, $y);
                    $this->tieOn();
                }
                if (!$this->stateSequinMode) {
                    $this->toggleSequins();
                }
                $this->sequinAt($x, $y);
            } elseif ($flags === EmbConstant::COLOR_CHANGE) {
                $this->tieOffTrimColorChange();
            } elseif ($flags === EmbConstant::NEEDLE_SET) {
                $this->tieOffTrimColorChange();
            } elseif ($flags === EmbConstant::STOP) {
                $this->stopHere();
            } elseif ($flags === EmbConstant::SLOW) {
                $this->slowCommandHere();
            } elseif ($flags === EmbConstant::FAST) {
                $this->fastCommandHere();
            } elseif ($flags === EmbConstant::END) {
                $this->endHere();
                break;
            }
            // On-the-fly Settings Commands.
            elseif ($flags === EmbConstant::CONTINGENCY_TIE_ON_THREE_SMALL) {
                $this->tieOnContingency = EmbConstant::CONTINGENCY_TIE_ON_THREE_SMALL;
            } elseif ($flags === EmbConstant::CONTINGENCY_TIE_OFF_THREE_SMALL) {
                $this->tieOffContingency = EmbConstant::CONTINGENCY_TIE_OFF_THREE_SMALL;
            } elseif ($flags === EmbConstant::CONTINGENCY_TIE_ON_NONE) {
                $this->tieOnContingency = EmbConstant::CONTINGENCY_TIE_ON_NONE;
            } elseif ($flags === EmbConstant::CONTINGENCY_TIE_OFF_NONE) {
                $this->tieOffContingency = EmbConstant::CONTINGENCY_TIE_OFF_NONE;
            } elseif ($flags === EmbConstant::OPTION_MAX_JUMP_LENGTH) {
                $this->maxJump = $this->stitch->x;
            } elseif ($flags === EmbConstant::OPTION_MAX_STITCH_LENGTH) {
                $this->maxStitch = $this->stitch->x;
            } elseif ($flags === EmbConstant::OPTION_EXPLICIT_TRIM) {
                $this->explicitTrim = true;
            } elseif ($flags === EmbConstant::OPTION_IMPLICIT_TRIM) {
                $this->explicitTrim = false;
            } elseif ($flags === EmbConstant::CONTINGENCY_LONG_STITCH_NONE) {
                $this->longStitchContingency = EmbConstant::CONTINGENCY_LONG_STITCH_NONE;
            } elseif ($flags === EmbConstant::CONTINGENCY_LONG_STITCH_JUMP_NEEDLE) {
                $this->longStitchContingency = EmbConstant::CONTINGENCY_LONG_STITCH_JUMP_NEEDLE;
            } elseif ($flags === EmbConstant::CONTINGENCY_LONG_STITCH_SEW_TO) {
                $this->longStitchContingency = EmbConstant::CONTINGENCY_LONG_STITCH_SEW_TO;
            } elseif ($flags === EmbConstant::CONTINGENCY_SEQUIN_REMOVE) {
                if ($this->stateSequinMode) { // if sequin_mode, turn it off.
                    $this->toggleSequins();
                }
                $this->sequinContingency = EmbConstant::CONTINGENCY_SEQUIN_REMOVE;
            } elseif ($flags === EmbConstant::CONTINGENCY_SEQUIN_STITCH) {
                if ($this->stateSequinMode) {
                    $this->toggleSequins();
                }
                $this->sequinContingency = EmbConstant::CONTINGENCY_SEQUIN_STITCH;
            } elseif ($flags === EmbConstant::CONTINGENCY_SEQUIN_JUMP) {
                if ($this->stateSequinMode) {
                    $this->toggleSequins();
                }
                $this->sequinContingency = EmbConstant::CONTINGENCY_SEQUIN_JUMP;
            } elseif ($flags === EmbConstant::CONTINGENCY_SEQUIN_UTILIZE) {
                $this->sequinContingency = EmbConstant::CONTINGENCY_SEQUIN_UTILIZE;
            } elseif ($flags === EmbConstant::MATRIX_TRANSLATE) {
                $this->matrix->postTranslate($this->stitch->x, $this->stitch->y);
            } elseif ($flags === EmbConstant::MATRIX_SCALE_ORIGIN) {
                $this->matrix->postScale($this->stitch->x, $this->stitch->y);
            } elseif ($flags === EmbConstant::MATRIX_ROTATE_ORIGIN) {
                $this->matrix->postRotate($this->stitch->x);
            } elseif ($flags === EmbConstant::MATRIX_SCALE) {
                $this->matrix->inverse();
                $q = $this->matrix->pointInMatrixSpace($this->needleX, $this->needleY);
                $this->matrix->inverse();
                $this->matrix->postScale($this->stitch->x, $this->stitch->y, $q[0], $q[1]);
            } elseif ($flags === EmbConstant::MATRIX_ROTATE) {
                $this->matrix->inverse();
                $q = $this->matrix->pointInMatrixSpace($this->needleX, $this->needleY);
                $this->matrix->inverse();
                $this->matrix->postRotate($this->stitch->x, $q[0], $q[1]);
            } elseif ($flags === EmbConstant::MATRIX_RESET) {
                $this->matrix->reset();
            }
        }
        if ($flags !== EmbConstant::END) {
            $this->endHere();
        }
    }

    public function updateNeedlePosition(float|int $x, float|int $y): void
    {
        $this->needleX = $x;
        $this->needleY = $y;
    }

    public function declareNotTrimmed(): void
    {
        if ($this->orderIndex === -1) {
            $this->nextChangeSequence();
        }
        $this->stateTrimmed = false;
    }

    public function addThreadChange(int $command, ?int $thread = null, ?int $needle = null, ?int $order = null): void
    {
        $cmd = EmbFunctions::encodeThreadChange($command, $thread, $needle, $order);
        $this->destinationPattern->stitches[] = new EmbStitch($this->needleX, $this->needleY, $cmd);
    }

    public function add(int $flags, float|int|null $x = null, float|int|null $y = null): void
    {
        $x ??= $this->needleX;
        $y ??= $this->needleY;
        $flags |= $this->highFlags;
        $this->destinationPattern->stitches[] = new EmbStitch($x, $y, $flags);
    }

    /**
     * Looks forward from current position and determines if anymore stitching will occur.
     */
    public function lookaheadStitch(): bool
    {
        $source = $this->sourcePattern->stitches;
        $n = count($source);
        for ($pos = $this->position; $pos < $n; $pos++) {
            $flags = $source[$pos]->command & EmbConstant::COMMAND_MASK;
            if ($flags === EmbConstant::STITCH) {
                return true;
            } elseif ($flags === EmbConstant::NEEDLE_AT) {
                return true;
            } elseif ($flags === EmbConstant::SEW_TO) {
                return true;
            } elseif ($flags === EmbConstant::TIE_ON) {
                return true;
            } elseif ($flags === EmbConstant::SEQUIN_EJECT) {
                return true;
            } elseif ($flags === EmbConstant::END) {
                return false;
            }
        }
        return false;
    }

    /**
     * Implements color break. Should add color changes as needed only.
     */
    public function colorBreak(): void
    {
        if ($this->orderIndex < 0) {
            return; // We haven't stitched anything, colorbreak happens before start. Ignore.
        }
        if (!$this->stateTrimmed) {
            $this->tieOff();
            if ($this->explicitTrim) {
                $this->trimHere();
            }
        }
        if (!$this->lookaheadStitch()) {
            return; // No more stitching will happen, colorchange unneeded.
        }
        $this->nextChangeSequence();
        $this->stateTrimmed = true;
    }

    public function tieOffTrimColorChange(): void
    {
        if (!$this->stateTrimmed) {
            $this->tieOff();
            if ($this->explicitTrim) {
                $this->trimHere();
            }
        }
        $this->nextChangeSequence();
        $this->stateTrimmed = true;
    }

    public function tieOffAndTrimIfNeeded(): void
    {
        if (!$this->stateTrimmed) {
            $this->tieOffAndTrim();
        }
    }

    public function tieOffAndTrim(): void
    {
        $this->tieOff();
        $this->trimHere();
    }

    public function tieOff(): void
    {
        if ($this->tieOffContingency === EmbConstant::CONTINGENCY_TIE_OFF_THREE_SMALL) {
            $stitches = $this->sourcePattern->stitches;
            $idx = $this->position - 1;
            if ($idx < 0) {
                $idx += count($stitches); // Python negative indexing wraps
            }
            if ($idx >= 0 && $idx < count($stitches)) {
                $b = $this->matrix->pointInMatrixSpace($stitches[$idx]);
                $flags = $b[2] & EmbConstant::COMMAND_MASK;
                if (
                    $flags === EmbConstant::STITCH
                    || $flags === EmbConstant::NEEDLE_AT
                    || $flags === EmbConstant::SEW_TO
                    || $flags === EmbConstant::SEQUIN_EJECT
                ) {
                    $this->lockStitch($this->needleX, $this->needleY, $b[0], $b[1], $this->maxStitch);
                }
            }
            // else: must be an island stitch. jump-stitch-jump
        }
    }

    public function tieOn(): void
    {
        if ($this->tieOnContingency === EmbConstant::CONTINGENCY_TIE_ON_THREE_SMALL) {
            $stitches = $this->sourcePattern->stitches;
            $idx = $this->position + 1;
            if ($idx < count($stitches)) {
                $b = $this->matrix->pointInMatrixSpace($stitches[$idx]);
                $flags = $b[2] & EmbConstant::COMMAND_MASK;
                if (
                    $flags === EmbConstant::STITCH
                    || $flags === EmbConstant::NEEDLE_AT
                    || $flags === EmbConstant::SEW_TO
                    || $flags === EmbConstant::SEQUIN_EJECT
                ) {
                    $this->lockStitch($this->needleX, $this->needleY, $b[0], $b[1], $this->maxStitch);
                }
            }
            // else: must be an island stitch. jump-stitch-jump
        }
    }

    public function trimHere(): void
    {
        if ($this->stateSequinMode) {
            // Can't trim in sequin mode. DST uses jumps to trigger sequin eject and to trim.
            $this->toggleSequins();
        }
        $this->add(EmbConstant::TRIM);
        $this->stateTrimmed = true;
    }

    /**
     * Sequin mode toggle can be called whenever but will only actually turn
     * on if set to utilize mode for the sequin contingency.
     */
    public function toggleSequins(): void
    {
        // NOTE: upstream adds SEQUIN_MODE whenever contingency is UTILIZE,
        // and flips state each call (acting as both on and off toggle;
        // writers interpret SEQUIN_MODE specially).
        if ($this->sequinContingency === EmbConstant::CONTINGENCY_SEQUIN_UTILIZE) {
            $this->add(EmbConstant::SEQUIN_MODE);
            $this->stateSequinMode = !$this->stateSequinMode;
        }
    }

    /**
     * Jumps close enough to stitch a position without violating length constraints.
     */
    public function jumpToWithinStitchrange(float|int $newX, float|int $newY): void
    {
        $this->interpolateGapStitches($this->needleX, $this->needleY, $newX, $newY, $this->maxJump, EmbConstant::JUMP);
        if ($this->fullJump) {
            if ($this->needleX != $newX || $this->needleY != $newY) {
                $this->jumpAt($newX, $newY);
            }
        }
    }

    public function jumpTo(float|int $newX, float|int $newY): void
    {
        $this->interpolateGapStitches($this->needleX, $this->needleY, $newX, $newY, $this->maxJump, EmbConstant::JUMP);
        $this->jumpAt($newX, $newY);
    }

    public function jumpAt(float|int $newX, float|int $newY): void
    {
        if ($this->stateSequinMode) {
            $this->toggleSequins(); // can't jump with sequin mode on.
        }
        $this->add(EmbConstant::JUMP, $newX, $newY);
        $this->updateNeedlePosition($newX, $newY);
    }

    public function stitchWithContingency(float|int $newX, float|int $newY): void
    {
        if ($this->longStitchContingency === EmbConstant::CONTINGENCY_LONG_STITCH_SEW_TO) {
            $this->sewTo($newX, $newY);
        } elseif ($this->longStitchContingency === EmbConstant::CONTINGENCY_LONG_STITCH_JUMP_NEEDLE) {
            $this->needleTo($newX, $newY);
        } else {
            $this->stitchAt($newX, $newY);
        }
    }

    /**
     * Stitches to a specific location, subdividing long stitches.
     */
    public function sewTo(float|int $newX, float|int $newY): void
    {
        $this->interpolateGapStitches($this->needleX, $this->needleY, $newX, $newY, $this->maxStitch, EmbConstant::STITCH);
        $this->stitchAt($newX, $newY);
    }

    /**
     * Inserts needle at specific location, adding jumps if needed.
     */
    public function needleTo(float|int $newX, float|int $newY): void
    {
        $this->interpolateGapStitches($this->needleX, $this->needleY, $newX, $newY, $this->maxStitch, EmbConstant::JUMP);
        $this->stitchAt($newX, $newY);
    }

    public function stitchAt(float|int $newX, float|int $newY): void
    {
        $this->add(EmbConstant::STITCH, $newX, $newY);
        $this->updateNeedlePosition($newX, $newY);
    }

    public function sequinAt(float|int $newX, float|int $newY): void
    {
        $contingency = $this->sequinContingency;
        if ($contingency === EmbConstant::CONTINGENCY_SEQUIN_REMOVE) {
            // Do not update the needle position or declare untrimmed.
            return;
        }
        $this->interpolateGapStitches($this->needleX, $this->needleY, $newX, $newY, $this->maxStitch, EmbConstant::STITCH);
        if ($contingency === EmbConstant::CONTINGENCY_SEQUIN_UTILIZE) {
            $this->add(EmbConstant::SEQUIN_EJECT, $newX, $newY);
        } elseif ($contingency === EmbConstant::CONTINGENCY_SEQUIN_JUMP) {
            $this->add(EmbConstant::JUMP, $newX, $newY);
        } elseif ($contingency === EmbConstant::CONTINGENCY_SEQUIN_STITCH) {
            $this->add(EmbConstant::STITCH, $newX, $newY);
        }
        $this->updateNeedlePosition($newX, $newY);
    }

    public function slowCommandHere(): void
    {
        if ($this->writesSpeeds) {
            $this->add(EmbConstant::SLOW);
        }
    }

    public function fastCommandHere(): void
    {
        if ($this->writesSpeeds) {
            $this->add(EmbConstant::FAST);
        }
    }

    public function stopHere(): void
    {
        $this->add(EmbConstant::STOP);
        $this->stateTrimmed = true;
    }

    public function endHere(): void
    {
        $this->add(EmbConstant::END);
        $this->stateTrimmed = true;
    }

    public function nextChangeSequence(): void
    {
        $this->orderIndex++;
        $change = $this->changeSequence[$this->orderIndex] ?? [null, null, null, null];
        if ($this->threadChangeCommand === EmbConstant::COLOR_CHANGE) {
            $this->destinationPattern->threadlist[] = $change[3];
            if ($this->orderIndex !== 0) {
                $this->addThreadChange(EmbConstant::COLOR_CHANGE, $change[1], $change[2]);
            }
        } elseif ($this->threadChangeCommand === EmbConstant::NEEDLE_SET) {
            // We do not append the thread, we already have all threads
            $this->addThreadChange(EmbConstant::NEEDLE_SET, $change[1], $change[2]);
        } elseif ($this->threadChangeCommand === EmbConstant::STOP) {
            $this->destinationPattern->threadlist[] = $change[3];
            $this->addThreadChange(EmbConstant::STOP, $change[1], $change[2]);
        }
        $this->stateTrimmed = true;
    }

    public function positionWillExceedConstraint(float|int|null $length = null, float|int|null $newX = null, float|int|null $newY = null): bool
    {
        if ($length === null) {
            $length = $this->maxStitch;
        }
        if ($newX === null || $newY === null) {
            $p = $this->matrix->pointInMatrixSpace($this->stitch->x, $this->stitch->y);
            $newX = $p[0];
            $newY = $p[1];
        }
        $distanceX = $newX - $this->needleX;
        $distanceY = $newY - $this->needleY;
        return abs($distanceX) > $length || abs($distanceY) > $length;
    }

    /**
     * Command sequence line to x, y, respecting length as maximum.
     * Does not arrive at (x, y); steps to within striking distance.
     */
    public function interpolateGapStitches(float|int $x0, float|int $y0, float|int $x1, float|int $y1, float|int $maxLength, int $data): void
    {
        $distanceX = $x1 - $x0;
        $distanceY = $y1 - $y0;
        if (abs($distanceX) > $maxLength || abs($distanceY) > $maxLength) {
            if ($data === EmbConstant::JUMP && $this->stateSequinMode) {
                $this->toggleSequins(); // can't jump with sequin mode on.
            }
            $stepsX = (int) ceil(abs($distanceX / ($maxLength * 1.0)));
            $stepsY = (int) ceil(abs($distanceY / ($maxLength * 1.0)));
            $steps = $stepsX > $stepsY ? $stepsX : $stepsY;
            if ($steps > 0) {
                $stepSizeX = $distanceX / $steps;
                $stepSizeY = $distanceY / $steps;
                $qx = $x0;
                $qy = $y0;
                for ($q = 1; $q < (int) $steps; $q++) {
                    // we need the gap stitches only, not start or end stitch.
                    $qx += $stepSizeX;
                    $qy += $stepSizeY;
                    $this->destinationPattern->stitches[] = new EmbStitch($qx, $qy, $data | $this->highFlags);
                    $this->updateNeedlePosition($qx, $qy);
                }
            }
        }
    }

    /**
     * Tie-on / tie-off lock stitch: from current location towards anchor
     * location. Ends again at lock location. May not exceed max_length.
     */
    public function lockStitch(float|int $x, float|int $y, float|int $anchorX, float|int $anchorY, float|int|null $maxLength = null): void
    {
        if ($maxLength === null) {
            $maxLength = $this->maxStitch;
        }
        $length = self::distance($x, $y, $anchorX, $anchorY);
        if ($length > $maxLength) {
            $p = self::oriented($x, $y, $anchorX, $anchorY, $maxLength);
            $anchorX = $p[0];
            $anchorY = $p[1];
        }
        foreach ([0.33, 0.66, 0.33, 0] as $amount) {
            $this->destinationPattern->stitches[] = new EmbStitch(
                self::towards($x, $anchorX, $amount),
                self::towards($y, $anchorY, $amount),
                EmbConstant::STITCH
            );
        }
    }

    public static function distanceSquared(float|int $x0, float|int $y0, float|int $x1, float|int $y1): float|int
    {
        $dx = $x1 - $x0;
        $dy = $y1 - $y0;
        $dx *= $dx;
        $dy *= $dy;
        return $dx + $dy;
    }

    public static function distance(float|int $x0, float|int $y0, float|int $x1, float|int $y1): float
    {
        return sqrt((float) self::distanceSquared($x0, $y0, $x1, $y1));
    }

    public static function towards(float|int $a, float|int $b, float|int $amount): float|int
    {
        return ($amount * ($b - $a)) + $a;
    }

    public static function angleRadians(float|int $x0, float|int $y0, float|int $x1, float|int $y1): float
    {
        return atan2($y1 - $y0, $x1 - $x0);
    }

    /**
     * From x0,y0 in the direction of x1,y1 in the distance of r.
     *
     * @return array{0:float, 1:float}
     */
    public static function oriented(float|int $x0, float|int $y0, float|int $x1, float|int $y1, float|int $r): array
    {
        $radians = self::angleRadians($x0, $y0, $x1, $y1);
        return [$x0 + ($r * cos($radians)), $y0 + ($r * sin($radians))];
    }
}
