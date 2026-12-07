<?php

declare(strict_types=1);

namespace PyEmbroidery;

use Generator;

/**
 * Port of pyembroidery/GcodeReader.py.
 */
final class GcodeReader
{
    /**
     * Tokenizes a gcode stream byte-by-byte, yielding command maps.
     *
     * @param resource $f
     * @return Generator<int, array<string, float|string>>
     */
    public static function parse($f): Generator
    {
        $comment = null;
        $code = "";
        $value = "";
        $commandMap = [];
        $ordA = ord("A");
        $ord_a = ord("a");
        $ordZ = ord("Z");
        $ord_z = ord("z");
        while (true) {
            $byte = fgetc($f);
            if ($byte === false) {
                break;
            }
            $isEnd = $byte === "\n" || $byte === "\r";
            if ($comment !== null) {
                if ($byte === ")" || $isEnd) {
                    $commandMap["comment"] = $comment;
                    $comment = null;
                    if (!$isEnd) {
                        continue;
                    }
                    // falls through on end-of-line, as upstream
                } else {
                    // Python decodes per-byte as utf8 and skips failures;
                    // single bytes >= 0x80 always fail a standalone decode.
                    if (ord($byte) < 128) {
                        $comment .= $byte;
                    }
                    continue;
                }
            }
            if ($byte === "(") {
                $comment = "";
                continue;
            } elseif ($byte === ";") {
                $comment = "";
                continue;
            } elseif ($byte === "\t") {
                continue;
            } elseif ($byte === " ") {
                continue;
            } elseif ($byte === "/" && strlen($code) === 0) {
                continue;
            }
            $b = ord($byte);
            if (($b >= ord("0") && $b <= ord("9")) || $byte === "+" || $byte === "-" || $byte === ".") {
                $value .= $byte;
                continue;
            }

            if ($ordA <= $b && $b <= $ordZ) {
                $b = $b - $ordA + $ord_a;
                $byte = chr($b);
            }
            $isLetter = $ord_a <= $b && $b <= $ord_z;
            if (($isLetter || $isEnd) && strlen($code) !== 0) {
                if ($value === '') {
                    throw new \InvalidArgumentException("Gcode value missing for code '{$code}'");
                }
                $commandMap[$code] = (float) $value;
                $code = "";
                $value = "";
            }
            if ($isLetter) {
                $code .= $byte;
                continue;
            } elseif ($isEnd) {
                if (count($commandMap) === 0) {
                    continue;
                }
                yield $commandMap;
                $commandMap = [];
                $code = "";
                $value = "";
                continue;
            }
        }
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $absoluteMode = true;
        $flipX = -1; // Assumes the GCode is flip_x, -1 is flip, 1 is normal
        $flipY = -1; // Assumes the Gcode is flip_y,  -1 is flip, 1 is normal
        $scale = 10.0; // Initially assume mm mode G20.
        foreach (self::parse($f) as $gc) {
            if (array_key_exists("comment", $gc)) {
                $comment = (string) $gc["comment"];
                if (str_contains($comment, "Thread")) {
                    $split = explode(" ", $comment);
                    $out->addThread($split[1] ?? '');
                }
            }

            if (array_key_exists("g", $gc)) {
                // Upstream condition reproduced with its operator precedence:
                // ("x" in gc and "y" in gc and gc["g"] == 0.0) or gc["g"] == 1.0
                if ((array_key_exists("x", $gc) && array_key_exists("y", $gc) && $gc["g"] == 0.0) || $gc["g"] == 1.0) {
                    if (!array_key_exists("x", $gc) || !array_key_exists("y", $gc)) {
                        throw new \RuntimeException("Gcode G0/G1 without X/Y coordinates");
                    }
                    if ($absoluteMode) {
                        $out->stitchAbs($gc["x"] * $scale * $flipX, $gc["y"] * $scale * $flipY);
                    } else {
                        $out->stitch($gc["x"] * $scale * $flipX, $gc["y"] * $scale * $flipY);
                    }
                    continue;
                }
                if ($gc["g"] == 21.0 || $gc["g"] == 71.0) {
                    $scale = 10.0; // g20 is mm mode. 10 1/10th mm in a mm.
                } elseif ($gc["g"] == 20.0 || $gc["g"] == 70.0) {
                    $scale = 254; // g20 is inch mode. 254 1/10th mm in an inch.
                } elseif ($gc["g"] == 90.0) {
                    $absoluteMode = true;
                } elseif ($gc["g"] == 91.0) {
                    $absoluteMode = false;
                }
            }
            if (array_key_exists("m", $gc)) {
                $v = $gc["m"];
                if ($v == 30 || $v == 2) {
                    $out->end();
                } elseif ($v == 0 || $v == 1) {
                    $out->colorChange();
                }
            }
        }
    }
}
