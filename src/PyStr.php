<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Reproduces Python str()/repr() formatting for the scalar values the
 * text writers interpolate. Notably Python str(100.0) === "100.0"
 * while PHP (string)100.0 === "100", and str(None) === "None".
 */
final class PyStr
{
    public static function format(mixed $value): string
    {
        if ($value === null) {
            return "None";
        }
        if (is_bool($value)) {
            return $value ? "True" : "False";
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return self::formatFloat($value);
        }
        if (is_string($value)) {
            return $value;
        }
        if ($value instanceof EmbThread) {
            return (string) $value;
        }
        return (string) $value;
    }

    public static function formatFloat(float $value): string
    {
        if (is_nan($value)) {
            return "nan";
        }
        if (is_infinite($value)) {
            return $value > 0 ? "inf" : "-inf";
        }
        // json_encode uses shortest round-trip representation like Python repr.
        $s = json_encode($value);
        if ($s === false) {
            $s = (string) $value;
        }
        if (!str_contains($s, '.') && !str_contains($s, 'e') && !str_contains($s, 'E')) {
            $s .= '.0';
        }
        return $s;
    }
}
