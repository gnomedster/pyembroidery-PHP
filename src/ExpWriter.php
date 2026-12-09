<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/ExpWriter.py.
 */
final class ExpWriter
{
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_JUMP;
    public const bool FULL_JUMP = true;
    public const bool ROUND = true;
    public const int MAX_JUMP_DISTANCE = 127;
    public const int MAX_STITCH_DISTANCE = 127;

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $xx = 0;
        $yy = 0;
        foreach ($pattern->stitches as $stitch) {
            $x = $stitch->x;
            $y = $stitch->y;
            $data = $stitch->command & EmbConstant::COMMAND_MASK;
            // Python int(round(...)) uses banker's rounding.
            $dx = (int) round($x - $xx, 0, PHP_ROUND_HALF_EVEN);
            $dy = (int) round($y - $yy, 0, PHP_ROUND_HALF_EVEN);
            // TRIM/COLOR_CHANGE/STOP records carry no displacement in
            // EXP; only advance the tracked position for records that do.
            if ($data === EmbConstant::STITCH || $data === EmbConstant::JUMP) {
                $xx += $dx;
                $yy += $dy;
            }
            if ($data === EmbConstant::STITCH) {
                $deltaX = $dx & 0xFF;
                $deltaY = (-$dy) & 0xFF;
                fwrite($f, chr($deltaX) . chr($deltaY));
            } elseif ($data === EmbConstant::JUMP) {
                $deltaX = $dx & 0xFF;
                $deltaY = (-$dy) & 0xFF;
                fwrite($f, "\x80\x04");
                fwrite($f, chr($deltaX) . chr($deltaY));
            } elseif ($data === EmbConstant::TRIM) {
                fwrite($f, "\x80\x80\x07\x00");
                continue;
            } elseif ($data === EmbConstant::COLOR_CHANGE) {
                fwrite($f, "\x80\x01\x00\x00");
                continue;
            } elseif ($data === EmbConstant::STOP) {
                fwrite($f, "\x80\x01\x00\x00");
                continue;
            } elseif ($data === EmbConstant::END) {
                // pass
            }
        }
    }
}
