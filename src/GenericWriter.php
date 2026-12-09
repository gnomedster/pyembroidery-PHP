<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/GenericWriter.py.
 *
 * Generic Writer writes generic data fit to a formatted set of strings.
 * Blocks are established by the first segment. Colors are established by
 * the first segment or the first segment after a color change or by a
 * needle_set. Documents are established by the first segment, or the
 * first segment after an end.
 *
 * Segment is the default for any command. Specific commands override
 * segment. Templates use Python str.format_map syntax ({key},
 * {key:.3f}, {{, }}), emulated by formatMap() below.
 */
class GenericWriter
{
    public const bool WRITES_SPEEDS = true;
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_UTILIZE;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $writer = new self($pattern, $f, $settings);
        $writer->writeOut();
    }

    protected EmbPattern $pattern;
    /** @var resource */
    protected mixed $f;
    /** @var array<string, mixed> */
    protected array $settings;

    protected mixed $metadataEntry = null;
    protected mixed $threadEntry = null;
    protected mixed $patternStart = null;
    protected mixed $patternEnd = null;
    protected mixed $documentStart = null;
    protected mixed $documentEnd = null;
    protected mixed $colorStart = null;
    protected mixed $colorEnd = null;
    protected mixed $colorJoin = null;
    protected mixed $blockStart = null;
    protected mixed $blockEnd = null;
    protected mixed $blockJoin = null;
    protected mixed $segmentStart = null;
    protected mixed $segment = null;
    protected mixed $segmentEnd = null;
    protected mixed $segmentJoin = null;
    protected mixed $stitchFirst = null;
    protected mixed $stitchLast = null;
    protected mixed $stitch = null;
    protected mixed $stop = null;
    protected mixed $jump = null;
    protected mixed $trim = null;
    protected mixed $needleSet = null;
    protected mixed $colorChange = null;
    protected mixed $sequin = null;
    protected mixed $sequinMode = null;
    protected mixed $slow = null;
    protected mixed $fast = null;
    protected mixed $end = null;

    /** @var array<string, mixed> */
    protected array $formatDictionary = [];
    protected bool $patternEstablished = false;
    protected bool $documentEstablished = false;
    protected bool $colorEstablished = false;
    protected bool $blockEstablished = false;
    protected int $documentIndex = -1;
    protected ?EmbThread $thread = null;
    protected int $threadIndex = -1;
    protected int $stitchIndex = -1;
    protected int $colorIndex = -1;
    protected int $blockIndex = -1;
    protected float|int $dx = 0;
    protected float|int $dy = 0;
    protected float|int $xx = 0;
    protected float|int $yy = 0;
    protected float|int $lastX = 0;
    protected float|int $lastY = 0;
    protected float $z = 0.0;
    protected float|int $zIncrement;

    protected ?EmbStitch $currentStitch = null;
    protected float|int|null $x = null;
    protected float|int|null $y = null;
    protected ?int $command = null;
    protected ?int $cmd = null;
    protected ?int $threadField = null;
    protected ?int $needle = null;
    protected ?int $order = null;
    protected ?string $cmdStr = null;

    protected bool $blockClosing = false;
    protected bool $colorClosing = false;
    protected bool $documentClosing = false;

    protected bool $blockOpening = false;
    protected bool $colorOpening = false;
    protected bool $documentOpening = false;

    protected int $commandIndex = 0;

    /** @var array<int, true> stitch indexes that open a block (for stitch_first) */
    protected array $firstStitchIndices = [];
    /** @var array<int, true> stitch indexes that close a block (for stitch_last) */
    protected array $lastStitchIndices = [];

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public function __construct(EmbPattern $pattern, $f, ?array $settings = null)
    {
        $this->pattern = $pattern;
        $this->f = $f;
        $settings ??= [];
        $this->settings = $settings;
        $this->metadataEntry = $settings["metadata_entry"] ?? null;
        $this->threadEntry = $settings["thread_entry"] ?? null;
        $this->patternStart = $settings["pattern_start"] ?? null;
        $this->patternEnd = $settings["pattern_end"] ?? null;
        $this->documentStart = $settings["document_start"] ?? null;
        $this->documentEnd = $settings["document_end"] ?? null;
        $this->colorStart = $settings["color_start"] ?? null;
        $this->colorEnd = $settings["color_end"] ?? null;
        $this->colorJoin = $settings["color_join"] ?? null;
        $this->blockStart = $settings["block_start"] ?? null;
        $this->blockEnd = $settings["block_end"] ?? null;
        $this->blockJoin = $settings["block_join"] ?? null;
        $this->segmentStart = $settings["segment_start"] ?? null;
        $this->segment = $settings["segment"] ?? null;
        $this->segmentEnd = $settings["segment_end"] ?? null;
        $this->segmentJoin = $settings["segment_join"] ?? null;
        $this->stitchFirst = $settings["stitch_first"] ?? null;
        $this->stitchLast = $settings["stitch_last"] ?? null;
        $this->stitch = $settings["stitch"] ?? null;
        $this->stop = $settings["stop"] ?? null;
        $this->jump = $settings["jump"] ?? null;
        $this->trim = $settings["trim"] ?? null;
        $this->needleSet = $settings["needle_set"] ?? null;
        $this->colorChange = $settings["color_change"] ?? null;
        $this->sequin = $settings["sequin"] ?? null;
        $this->sequinMode = $settings["sequin_mode"] ?? null;
        $this->slow = $settings["slow"] ?? null;
        $this->fast = $settings["fast"] ?? null;
        $this->end = $settings["end"] ?? null;

        $this->zIncrement = $settings["stitch_z_travel"] ?? 10.0;
    }

    /**
     * Emulates Python str.format_map(mapping) for the placeholder forms
     * used by embroidery templates: {key}, {key:spec}, {{, }} and
     * nested replacement in specs.
     *
     * @param array<string, mixed> $mapping
     */
    public static function formatMap(string $template, array $mapping): string
    {
        $out = "";
        $len = strlen($template);
        $i = 0;
        while ($i < $len) {
            $ch = $template[$i];
            if ($ch === "{") {
                if ($i + 1 < $len && $template[$i + 1] === "{") {
                    $out .= "{";
                    $i += 2;
                    continue;
                }
                // find matching close brace, allowing one nested level in spec
                $depth = 1;
                $j = $i + 1;
                while ($j < $len && $depth > 0) {
                    if ($template[$j] === "{") {
                        $depth++;
                    } elseif ($template[$j] === "}") {
                        $depth--;
                        if ($depth === 0) {
                            break;
                        }
                    }
                    $j++;
                }
                if ($depth !== 0) {
                    throw new \InvalidArgumentException("Single '{' encountered in format string");
                }
                $field = substr($template, $i + 1, $j - $i - 1);
                $out .= self::formatField($field, $mapping);
                $i = $j + 1;
                continue;
            }
            if ($ch === "}") {
                if ($i + 1 < $len && $template[$i + 1] === "}") {
                    $out .= "}";
                    $i += 2;
                    continue;
                }
                throw new \InvalidArgumentException("Single '}' encountered in format string");
            }
            $out .= $ch;
            $i++;
        }
        return $out;
    }

    /** @param array<string, mixed> $mapping */
    private static function formatField(string $field, array $mapping): string
    {
        // split name / conversion / spec
        $spec = "";
        $colonPos = strpos($field, ":");
        if ($colonPos !== false) {
            $spec = substr($field, $colonPos + 1);
            $field = substr($field, 0, $colonPos);
        }
        $conversion = null;
        $bangPos = strpos($field, "!");
        if ($bangPos !== false) {
            $conversion = substr($field, $bangPos + 1, 1);
            $field = substr($field, 0, $bangPos);
        }
        // resolve nested replacement fields inside the spec
        if (str_contains($spec, "{")) {
            $spec = self::formatMap($spec, $mapping);
        }
        if (!array_key_exists($field, $mapping)) {
            throw new \InvalidArgumentException("Format field '{$field}' not found");
        }
        $value = $mapping[$field];
        if ($conversion === "s") {
            $value = PyStr::format($value);
        } elseif ($conversion === "r") {
            $value = is_string($value) ? "'" . $value . "'" : PyStr::format($value);
        }
        return self::applyFormatSpec($value, $spec);
    }

    private static function applyFormatSpec(mixed $value, string $spec): string
    {
        if ($spec === "") {
            return PyStr::format($value);
        }
        // subset of Python format-spec mini-language -> sprintf
        if (!preg_match('/^(?:(.)?([<>\^=]))?([+\- ])?(#)?(0)?(\d*)(,)?(?:\.(\d+))?([bcdeEfFgGnosxX%])?$/', $spec, $m)) {
            // fall back to plain string form
            return PyStr::format($value);
        }
        $align = $m[2] ?? '';
        $sign = $m[3] ?? '';
        $zero = $m[5] ?? '';
        $width = $m[6] ?? '';
        $precision = $m[8] ?? '';
        $type = $m[9] ?? '';

        $isNumber = is_int($value) || is_float($value);

        if ($type === "") {
            $widthInt = $width === '' ? 0 : (int) $width;
            if ($isNumber) {
                // Python typeless numbers: int behaves like 'd', float
                // like repr(shortest) unless a precision is given, in
                // which case it is significant digits ('g'-style).
                if ($precision !== '') {
                    $core = is_int($value)
                        ? ($value === 0 ? '0' : sprintf("%.{$precision}d", $value))
                        : sprintf("%.{$precision}g", (float) $value);
                } else {
                    $core = PyStr::format($value);
                }
                $signPrefix = '';
                if (!str_starts_with($core, '-')) {
                    if ($sign === '+') {
                        $signPrefix = '+';
                    } elseif ($sign === ' ') {
                        $signPrefix = ' ';
                    }
                }
                $signed = $signPrefix . $core;
                if ($widthInt <= 0 || strlen($signed) >= $widthInt) {
                    return $signed;
                }
                if ($align === '<') {
                    return str_pad($signed, $widthInt, ' ', STR_PAD_RIGHT);
                }
                if ($align === '^') {
                    return self::centerPad($signed, $widthInt);
                }
                if ($align === '=') {
                    return self::padAfterSign($signed, $widthInt, $zero === '0' ? '0' : ' ');
                }
                // default right-align (numbers)
                if ($zero === '0') {
                    return self::padAfterSign($signed, $widthInt, '0');
                }
                return str_pad($signed, $widthInt, ' ', STR_PAD_LEFT);
            }
            $formatted = PyStr::format($value);
            if ($precision !== '') {
                $formatted = substr($formatted, 0, (int) $precision);
            }
            return self::pad($formatted, $widthInt, $align, $zero === '0');
        }
        if ($type === 's') {
            $formatted = PyStr::format($value);
            if ($precision !== '') {
                $formatted = substr($formatted, 0, (int) $precision);
            }
            return self::pad($formatted, $width === '' ? 0 : (int) $width, $align, false);
        }
        if (!$isNumber) {
            return PyStr::format($value);
        }
        $widthInt = $width === '' ? 0 : (int) $width;
        // '^' centring and '=' space-padding are applied after sprintf
        // (sprintf only knows left/right alignment).
        $includeWidth = $widthInt > 0 && $align !== '^' && !($align === '=' && $zero !== '0');
        $fmt = '%';
        if ($align === '<') {
            $fmt .= '-';
        }
        if ($sign === '+' || $sign === ' ') {
            $fmt .= $sign;
        }
        if ($zero === '0' && $align !== '<') {
            $fmt .= '0';
        }
        if ($includeWidth) {
            $fmt .= $width;
        }
        if ($precision !== '') {
            $fmt .= '.' . $precision;
        }
        $fmt .= match ($type) {
            'd', 'b', 'c', 'o', 'x', 'X' => $type === 'd' ? 'd' : $type,
            'e', 'E', 'f', 'F', 'g', 'G' => strtolower($type) === 'f' && $type === 'F' ? 'f' : $type,
            '%' => 'f',
            default => 's',
        };
        if ($type === '%') {
            $result = sprintf($fmt, (float) $value * 100) . '%';
        } elseif (in_array($type, ['d', 'b', 'c', 'o', 'x', 'X'], true)) {
            // sprintf %b/%o are PHP-supported; %c prints a character
            $result = sprintf($fmt, (int) $value);
        } elseif (in_array($type, ['e', 'E', 'f', 'F', 'g', 'G'], true)) {
            $result = sprintf($fmt, (float) $value);
            $result = ($type === 'F' || $type === 'E' || $type === 'G') ? strtoupper($result) : $result;
        } else {
            $result = sprintf($fmt, $value);
        }
        if ($align === '^' && $widthInt > 0) {
            return self::centerPad($result, $widthInt);
        }
        if ($align === '=' && $zero !== '0' && $widthInt > 0) {
            return self::padAfterSign($result, $widthInt, ' ');
        }
        return $result;
    }

    private static function pad(string $formatted, int $width, string $align, bool $zeroPad): string
    {
        if ($width <= 0 || strlen($formatted) >= $width) {
            return $formatted;
        }
        if ($align === '<') {
            return str_pad($formatted, $width, ' ', STR_PAD_RIGHT);
        }
        if ($align === '^') {
            return self::centerPad($formatted, $width);
        }
        if ($zeroPad) {
            return str_pad($formatted, $width, '0', STR_PAD_LEFT);
        }
        return str_pad($formatted, $width, ' ', STR_PAD_LEFT);
    }

    /** Centres with spaces; the extra pad character goes on the right (Python '^'). */
    private static function centerPad(string $formatted, int $width): string
    {
        $totalPad = $width - strlen($formatted);
        if ($totalPad <= 0) {
            return $formatted;
        }
        $left = intdiv($totalPad, 2);
        return str_repeat(' ', $left) . $formatted . str_repeat(' ', $totalPad - $left);
    }

    /** Pads after a leading sign character (Python '=' alignment / zero-padding). */
    private static function padAfterSign(string $formatted, int $width, string $padChar): string
    {
        $len = strlen($formatted);
        if ($width <= $len) {
            return $formatted;
        }
        $signLen = 0;
        if ($len > 0 && ($formatted[0] === '-' || $formatted[0] === '+' || $formatted[0] === ' ')) {
            $signLen = 1;
        }
        $pad = str_repeat($padChar, $width - $len);
        return substr($formatted, 0, $signLen) . $pad . substr($formatted, $signLen);
    }

    private function writeTemplate(mixed $template): void
    {
        WriteHelper::writeStringUtf8($this->f, self::formatMap((string) $template, $this->formatDictionary));
    }

    protected function writeOpens(): void
    {
        if ($this->documentOpening) {
            $this->documentOpening = false;
            if ($this->documentStart !== null) {
                $this->writeTemplate($this->documentStart);
            }
        }
        if ($this->colorOpening) {
            $this->colorOpening = false;
            if ($this->colorJoin !== null && $this->colorIndex !== 0) {
                $this->writeTemplate($this->colorJoin);
            }
            if ($this->colorStart !== null) {
                $this->writeTemplate($this->colorStart);
            }
        }
        if ($this->blockOpening) {
            $this->blockOpening = false;
            if ($this->blockJoin !== null && $this->blockIndex !== 0) {
                $this->writeTemplate($this->blockJoin);
            }
            if ($this->blockStart !== null) {
                $this->writeTemplate($this->blockStart);
            }
        }
    }

    protected function writeCloses(): void
    {
        if ($this->blockClosing) {
            $this->blockClosing = false;
            if ($this->blockEnd !== null) {
                $this->writeTemplate($this->blockEnd);
            }
        }
        if ($this->colorClosing) {
            $this->colorClosing = false;
            if ($this->colorEnd !== null) {
                $this->writeTemplate($this->colorEnd);
            }
        }
        if ($this->documentClosing) {
            $this->documentClosing = false;
            if ($this->documentEnd !== null) {
                $this->writeTemplate($this->documentEnd);
            }
        }
    }

    protected function getWriteSegment(?int $cmd): mixed
    {
        // SEQUIN_MODE
        if ($cmd === EmbConstant::SEQUIN_MODE && $this->sequinMode !== null) {
            return $this->sequinMode;
        }
        // SEQUIN
        if ($cmd === EmbConstant::SEQUIN_EJECT && $this->sequin !== null) {
            return $this->sequin;
        }
        // STITCH
        if ($cmd === EmbConstant::STITCH && $this->stitch !== null) {
            return $this->stitch;
        }
        // TRIM
        if ($cmd === EmbConstant::TRIM && $this->trim !== null) {
            return $this->trim;
        }
        // JUMP
        if ($cmd === EmbConstant::JUMP && $this->jump !== null) {
            return $this->jump;
        }
        // COLOR CHANGE
        if ($cmd === EmbConstant::COLOR_CHANGE && $this->colorChange !== null) {
            return $this->colorChange;
        }
        // NEEDLE SET
        if ($cmd === EmbConstant::NEEDLE_SET && $this->needleSet !== null) {
            return $this->needleSet;
        }
        // STOP COMMAND
        if ($cmd === EmbConstant::STOP && $this->stop !== null) {
            return $this->stop;
        }
        // SLOW COMMAND
        if ($cmd === EmbConstant::SLOW && $this->slow !== null) {
            return $this->slow;
        }
        // FAST COMMAND
        if ($cmd === EmbConstant::FAST && $this->fast !== null) {
            return $this->fast;
        }
        // END COMMAND
        if ($cmd === EmbConstant::END && $this->end !== null) {
            return $this->end;
        }
        // GENERIC SEGMENT
        return $this->segment;
    }

    protected function setDocumentStatistics(): void
    {
        $pattern = $this->pattern;
        $this->formatDictionary = [...$this->formatDictionary, ...$pattern->extras];

        $bounds = $pattern->bounds(); // convert to mm.
        $width = $bounds[2] - $bounds[0];
        $height = $bounds[3] - $bounds[1];

        $stitchCounts = [];
        foreach ($pattern->stitches as $s) {
            $command = $s->command & EmbConstant::COMMAND_MASK;
            $stitchCounts[$command] = ($stitchCounts[$command] ?? 0) + 1;
        }

        $names = EmbFunctions::getCommonNameDictionary();
        foreach ($names as $nameKey => $nameValue) {
            $value = strtolower($nameValue);
            $this->formatDictionary[$value . "_count"] = $stitchCounts[$nameKey] ?? 0;
        }
        $this->formatDictionary = [...$this->formatDictionary, ...[
            "stitch_total" => $pattern->countStitches(),
            "thread_total" => $pattern->countThreads(),
            "extents_left" => $bounds[0],
            "extends_top" => $bounds[1],
            "extends_right" => $bounds[2],
            "extends_bottom" => $bounds[3],
            "extends_width" => $width,
            "extends_height" => $height,
            "extents_left_mm" => $bounds[0] / 10.0,
            "extends_top_mm" => $bounds[1] / 10.0,
            "extends_right_mm" => $bounds[2] / 10.0,
            "extends_bottom_mm" => $bounds[3] / 10.0,
            "extends_width_mm" => $width / 10.0,
            "extends_height_mm" => $height / 10.0,
        ]];
    }

    protected function updatePositions(float|int $x, float|int $y, ?int $cmd): void
    {
        $this->dx = $x - $this->lastX;
        $this->dy = $y - $this->lastY;
        // Python round() is half-to-even
        $idx = (int) round($x - $this->xx, 0, PHP_ROUND_HALF_EVEN);
        $idy = (int) round($y - $this->yy, 0, PHP_ROUND_HALF_EVEN);
        $this->xx += $idx;
        $this->yy += $idy;
        $this->formatDictionary = [...$this->formatDictionary, ...[
            "x" => $x,
            "y" => $y,
            "z" => $this->z,
            "_x" => -$x,
            "_y" => -$y,
            "dx" => $this->dx,
            "dy" => $this->dy,
            "idx" => $idx,
            "idy" => $idy,
            "_idx" => -$idx,
            "_idy" => -$idy,
            "ix" => $this->xx,
            "iy" => $this->yy,
            "_ix" => -$this->xx,
            "_iy" => -$this->yy,
            "last_x" => $this->lastX,
            "last_y" => $this->lastY,
            "_last_x" => -$this->lastX,
            "_last_y" => -$this->lastY,
        ]];
        if ($cmd === EmbConstant::STITCH) {
            $this->z += $this->zIncrement;
        }
        $this->lastX = $x;
        $this->lastY = $y;
    }

    protected function updateCommand(): void
    {
        try {
            if (!isset($this->pattern->stitches[$this->commandIndex])) {
                throw new \OutOfBoundsException();
            }
            $this->currentStitch = $this->pattern->stitches[$this->commandIndex];
            $this->x = $this->currentStitch->x;
            $this->y = $this->currentStitch->y;
            $this->command = $this->currentStitch->command;
            [$this->cmd, $this->threadField, $this->needle, $this->order] = EmbFunctions::decodeEmbroideryCommand($this->command);
            $names = EmbFunctions::getCommonNameDictionary();
            if (!isset($names[$this->cmd])) {
                throw new \InvalidArgumentException("Unknown command {$this->cmd}");
            }
            $this->cmdStr = $names[$this->cmd];
        } catch (\OutOfBoundsException) {
            $this->currentStitch = null;
            $this->x = null;
            $this->y = null;
            $this->command = null;
            $this->cmd = null;
            $this->threadField = null;
            $this->needle = null;
            $this->order = null;
            $this->cmdStr = null;
        }
        $this->formatDictionary = [...$this->formatDictionary, ...[
            "index" => $this->commandIndex,
            "command" => $this->command,
            "cmd_str" => $this->cmdStr,
            "cmd" => $this->cmd,
            "cmd_thread" => $this->threadField,
            "cmd_needle" => $this->needle,
            "cmd_order" => $this->order,
        ]];
    }

    protected function openPattern(): void
    {
        if (!$this->patternEstablished) {
            $this->patternEstablished = true;
            if ($this->patternStart !== null) {
                $this->writeTemplate($this->patternStart);
            }
        }
    }

    protected function openDocument(): void
    {
        // DOCUMENT START
        if (!$this->documentEstablished) {
            $this->documentEstablished = true;
            $this->documentIndex++;
            $this->documentOpening = true;
            $this->colorIndex = 0;

            $this->formatDictionary = [...$this->formatDictionary, ...[
                "document_index" => $this->documentIndex,
                "document_index1" => $this->documentIndex + 1,
                "color_index" => $this->colorIndex,
                "color_index1" => $this->colorIndex + 1,
                "block_index" => $this->blockIndex,
                "block_index1" => $this->blockIndex + 1,
            ]];
        }
    }

    protected function openColor(): void
    {
        // COLOR START
        if (!$this->colorEstablished) {
            $this->colorEstablished = true;
            $this->threadIndex++;
            $this->colorOpening = true;

            $this->thread = $this->pattern->getThreadOrFiller($this->threadIndex);
            $this->blockIndex = 0;
            $this->colorIndex++;
            $this->formatDictionary = [...$this->formatDictionary, ...[
                "document_index" => $this->documentIndex,
                "document_index1" => $this->documentIndex + 1,
                "color_index" => $this->colorIndex,
                "color_index1" => $this->colorIndex + 1,
                "block_index" => $this->blockIndex,
                "block_index1" => $this->blockIndex + 1,
            ]];
        }
    }

    protected function openBlock(): void
    {
        // BLOCK START
        if (!$this->blockEstablished) {
            $this->blockEstablished = true;
            $this->blockIndex++;
            $this->blockOpening = true;
            $this->formatDictionary = [...$this->formatDictionary, ...[
                "document_index" => $this->documentIndex,
                "document_index1" => $this->documentIndex + 1,
                "color_index" => $this->colorIndex,
                "color_index1" => $this->colorIndex + 1,
                "block_index" => $this->blockIndex,
                "block_index1" => $this->blockIndex + 1,
            ]];
        }
    }

    protected function writeSegment(string|array $segment): void
    {
        // SEGMENT
        if ($this->segmentStart !== null) {
            $this->writeTemplate($this->segmentStart);
        }

        $this->writeTemplate($segment);

        // SEGMENT JOIN
        if ($this->segmentJoin !== null) {
            $this->writeTemplate($this->segmentJoin);
        }

        // SEGMENT_END
        if ($this->segmentEnd !== null) {
            $this->writeTemplate($this->segmentEnd);
        }
    }

    protected function closePattern(): void
    {
        if ($this->patternEstablished) {
            $this->patternEstablished = false;
            if ($this->patternEnd !== null) {
                $this->writeTemplate($this->patternEnd);
            }
        }
    }

    protected function closeDocument(): void
    {
        // DOCUMENT END
        if ($this->documentEstablished) {
            $this->documentEstablished = false;
            $this->documentClosing = true;
        }
    }

    protected function closeColor(): void
    {
        // COLOR END
        if ($this->colorEstablished) {
            $this->colorEstablished = false;
            $this->colorClosing = true;
        }
    }

    protected function closeBlock(): void
    {
        // BLOCK END
        if ($this->blockEstablished) {
            $this->blockEstablished = false;
            $this->blockClosing = true;
        }
    }

    /**
     * Precomputes which STITCH indexes are first/last in their block,
     * mirroring the open/close rules in writeOut(): blocks open on
     * SEQUIN_MODE/SEQUIN_EJECT/STITCH/JUMP/STOP/SLOW/FAST/END and close
     * after TRIM/COLOR_CHANGE/END segments. Only segment-bearing
     * commands participate, exactly as in the main loop.
     */
    protected function computeFirstLastStitchIndices(): void
    {
        $this->firstStitchIndices = [];
        $this->lastStitchIndices = [];
        if ($this->stitchFirst === null && $this->stitchLast === null) {
            return;
        }
        $blockOpening = [
            EmbConstant::SEQUIN_MODE => true,
            EmbConstant::SEQUIN_EJECT => true,
            EmbConstant::STITCH => true,
            EmbConstant::JUMP => true,
            EmbConstant::STOP => true,
            EmbConstant::SLOW => true,
            EmbConstant::FAST => true,
            EmbConstant::END => true,
        ];
        $blockClosing = [
            EmbConstant::TRIM => true,
            EmbConstant::COLOR_CHANGE => true,
            EmbConstant::END => true,
        ];

        $blockEstablished = false;
        $lastStitchInBlock = null;
        foreach ($this->pattern->stitches as $index => $stitch) {
            $cmd = $stitch->command & EmbConstant::COMMAND_MASK;
            $segment = $this->getWriteSegment($cmd);
            $present = $segment !== null
                || ($cmd === EmbConstant::STITCH && ($this->stitchFirst !== null || $this->stitchLast !== null));
            if (!$present) {
                continue;
            }
            if ($cmd === EmbConstant::STITCH && !$blockEstablished) {
                $this->firstStitchIndices[$index] = true;
            }
            if (isset($blockOpening[$cmd])) {
                $blockEstablished = true;
            }
            if ($cmd === EmbConstant::STITCH) {
                $lastStitchInBlock = $index;
            }
            if (isset($blockClosing[$cmd])) {
                if ($lastStitchInBlock !== null) {
                    $this->lastStitchIndices[$lastStitchInBlock] = true;
                    $lastStitchInBlock = null;
                }
                $blockEstablished = false;
            }
        }
        if ($lastStitchInBlock !== null) {
            $this->lastStitchIndices[$lastStitchInBlock] = true;
        }
    }

    public function writeOut(): void
    {
        // DOCUMENT STATISTICS
        $this->setDocumentStatistics();

        $this->openPattern();
        if ($this->metadataEntry !== null) {
            $metadataIndex = 0;
            foreach ($this->pattern->extras as $key => $value) {
                $this->formatDictionary = [...$this->formatDictionary, ...[
                    "metadata_index" => $metadataIndex,
                    "metadata_key" => (string) $key,
                    "metadata_value" => is_array($value) ? (string) json_encode($value) : PyStr::format($value),
                ]];
                $this->writeTemplate($this->metadataEntry);
                $metadataIndex++;
            }
        }

        if ($this->threadEntry !== null) {
            foreach ($this->pattern->threadlist as $i => $thread) {
                $this->formatDictionary = [...$this->formatDictionary, ...[
                    "thread_index" => $i,
                    "thread_color" => $thread->hexColor(),
                    "thread_description" => $thread->description,
                    "thread_brand" => $thread->brand,
                    "thread_catalog_number" => $thread->catalogNumber,
                    "thread_chart" => $thread->chart,
                    "thread_details" => $thread->details,
                    "thread_weight" => $thread->weight,
                    "thread_red" => $thread->getRed(),
                    "thread_green" => $thread->getGreen(),
                    "thread_blue" => $thread->getBlue(),
                ]];
                $this->writeTemplate($this->threadEntry);
            }
        }
        $this->computeFirstLastStitchIndices();
        $total = count($this->pattern->stitches);
        for ($this->commandIndex = 0; $this->commandIndex < $total; $this->commandIndex++) {
            $this->updateCommand();
            $writeSegment = $this->getWriteSegment($this->cmd);
            if ($this->cmd === EmbConstant::STITCH) {
                // stitch_first overrides stitch for the first stitch in a
                // block; stitch_last overrides for the last stitch in a
                // block. (Documented upstream, but never implemented
                // there; first takes precedence for a 1-stitch block.)
                if (isset($this->firstStitchIndices[$this->commandIndex]) && $this->stitchFirst !== null) {
                    $writeSegment = $this->stitchFirst;
                } elseif (isset($this->lastStitchIndices[$this->commandIndex]) && $this->stitchLast !== null) {
                    $writeSegment = $this->stitchLast;
                }
            }

            // MAIN CODE, there is something to write.
            if ($writeSegment !== null) {
                if (is_array($writeSegment)) {
                    [$keyTemplate, $default] = $writeSegment[null];
                    $key = self::formatMap((string) $keyTemplate, $this->formatDictionary);
                    $writeSegment = $writeSegment[$key] ?? $default;
                }
                $this->updatePositions($this->x, $this->y, $this->cmd);
                if ($this->cmd === EmbConstant::SEQUIN_MODE) {
                    $this->openDocument();
                    $this->openColor();
                    $this->openBlock();
                }

                // SEQUIN
                if ($this->cmd === EmbConstant::SEQUIN_EJECT) {
                    $this->openDocument();
                    $this->openColor();
                    $this->openBlock();
                }

                // STITCH
                if ($this->cmd === EmbConstant::STITCH) {
                    $this->openDocument();
                    $this->openColor();
                    $this->openBlock();
                }

                // TRIM
                if ($this->cmd === EmbConstant::TRIM) {
                    $this->openDocument();
                    $this->openColor();
                }

                // JUMP
                if ($this->cmd === EmbConstant::JUMP) {
                    $this->openDocument();
                    $this->openColor();
                    $this->openBlock();
                }

                // COLOR CHANGE
                if ($this->cmd === EmbConstant::COLOR_CHANGE) {
                    $this->openDocument();
                }

                // NEEDLE SET
                if ($this->cmd === EmbConstant::NEEDLE_SET) {
                    $this->openDocument();
                    $this->openColor();
                }

                // STOP COMMAND
                if ($this->cmd === EmbConstant::STOP) {
                    $this->openDocument();
                    $this->openColor();
                    $this->openBlock();
                }

                // SLOW COMMAND
                if ($this->cmd === EmbConstant::SLOW) {
                    $this->openDocument();
                    $this->openColor();
                    $this->openBlock();
                }

                // FAST COMMAND
                if ($this->cmd === EmbConstant::FAST) {
                    $this->openDocument();
                    $this->openColor();
                    $this->openBlock();
                }

                // END COMMAND
                if ($this->cmd === EmbConstant::END) {
                    $this->openDocument();
                    $this->openColor();
                    $this->openBlock();
                }

                $this->writeOpens();
                $this->writeSegment($writeSegment);

                if ($this->cmd === EmbConstant::SEQUIN_MODE) {
                    // pass
                }

                // SEQUIN
                if ($this->cmd === EmbConstant::SEQUIN_EJECT) {
                    // pass
                }

                // STITCH
                if ($this->cmd === EmbConstant::STITCH) {
                    // pass
                }

                // TRIM
                if ($this->cmd === EmbConstant::TRIM) {
                    $this->closeBlock();
                }

                // JUMP
                if ($this->cmd === EmbConstant::JUMP) {
                    // pass
                }

                // COLOR CHANGE
                if ($this->cmd === EmbConstant::COLOR_CHANGE) {
                    $this->closeBlock();
                    $this->closeColor();
                }

                // NEEDLE SET
                if ($this->cmd === EmbConstant::NEEDLE_SET) {
                    // pass
                }

                // STOP COMMAND
                if ($this->cmd === EmbConstant::STOP) {
                    // pass
                }

                // SLOW COMMAND
                if ($this->cmd === EmbConstant::SLOW) {
                    // pass
                }

                // FAST COMMAND
                if ($this->cmd === EmbConstant::FAST) {
                    // pass
                }

                // END COMMAND
                if ($this->cmd === EmbConstant::END) {
                    $this->closeBlock();
                    $this->closeColor();
                    $this->closeDocument();
                }
                $this->writeCloses();
            }
        }

        $this->closeBlock();
        $this->closeColor();
        $this->closeDocument();
        // Flush end templates even when no END segment was written
        // (upstream sets the closing flags but never writes them).
        $this->writeCloses();
        $this->closePattern();
    }
}
