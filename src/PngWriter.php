<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/PngWriter.py (custom rasterizer ported verbatim;
 * GD is deliberately NOT used so pixels match upstream).
 */
final class PngWriter
{
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_STITCH;
    public const bool FULL_JUMP = true;

    /**
     * Writes PNG file to disk. Buffer must be RGBA * width * height.
     */
    public static function writePng(string $buf, int $width, int $height): string
    {
        $widthByte4 = $width * 4;
        $rawData = "";
        for ($span = 0; $span < $height * $width * 4; $span += $widthByte4) {
            $rawData .= "\x00" . substr($buf, $span, $widthByte4);
        }

        $pngPack = function (string $pngTag, string $data): string {
            $chunkHead = $pngTag . $data;
            return pack('N', strlen($data))
                . $chunkHead
                . pack('N', crc32($chunkHead) & 0xFFFFFFFF);
        };

        $compressed = gzcompress($rawData, 9);
        if ($compressed === false) {
            throw new \RuntimeException("PNG compression failed");
        }

        return "\x89PNG\r\n\x1a\n"
            . $pngPack("IHDR", pack('NNC5', $width, $height, 8, 6, 0, 0, 0))
            . $pngPack("IDAT", $compressed)
            . $pngPack("IEND", "");
    }

    /**
     * @param array{0:int|float,1:int|float,2:int|float,3:int|float} $extends
     */
    public static function drawGuides(PngBuffer $drawBuff, array $extends): void
    {
        $width = (int) ($extends[2] - $extends[0]);
        $height = (int) ($extends[3] - $extends[1]);
        $drawBuff->setColor(0, 0, 0, 255);
        $drawBuff->lineWidth = 1;
        $minX = (int) $extends[0];
        $minY = (int) $extends[1];
        $points = 50;
        $drawBuff->drawText(0, 0, "mm");
        // Python range() with % semantics: min_x % points is floor-mod.
        $startX = $points - ((($minX % $points) + $points) % $points);
        for ($x = $startX; $x < $width - 30; $x += $points) {
            if ($x < 30) {
                continue;
            }
            $drawBuff->drawText($x, 0, (string) (int) (($x + $minX) / 10), true);
            $drawBuff->drawLine($x, 0, $x, 30);
        }
        $startY = $points - ((($minY % $points) + $points) % $points);
        for ($y = $startY; $y < $height - 30; $y += $points) {
            if ($y < 30) {
                continue;
            }
            $drawBuff->drawText(0, $y, (string) (int) (($y + $minY) / 10));
            $drawBuff->drawLine(0, $y, 30, $y);
        }
    }

    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        $settings ??= [];
        $guides = $settings["guides"] ?? false;
        $extends = $pattern->bounds();
        $pattern->translate(-$extends[0], -$extends[1]);
        $width = (int) ($extends[2] - $extends[0]);
        $height = (int) ($extends[3] - $extends[1]);
        $drawBuff = new PngBuffer($width, $height);
        $drawBuff->fancy = $settings["fancy"] ?? false;
        $background = $settings["background"] ?? null;
        if ($background !== null) {
            $b = new EmbThread();
            $b->set($background);
            $drawBuff->background($b->getRed(), $b->getGreen(), $b->getBlue(), 0xFF);
        }
        $linewidth = $settings["linewidth"] ?? null;
        if ($linewidth !== null && is_int($linewidth)) {
            $drawBuff->lineWidth = $linewidth;
        }

        foreach ($pattern->getAsStitchblock() as [$block, $thread]) {
            $drawBuff->setColor(
                $thread->getRed(),
                $thread->getGreen(),
                $thread->getBlue(),
                255
            );
            $lastX = null;
            $lastY = null;
            foreach ($block as $stitch) {
                $x = (int) $stitch->x;
                $y = (int) $stitch->y;
                if ($lastX !== null) {
                    $drawBuff->drawLine($lastX, $lastY, $x, $y);
                }
                $lastX = $x;
                $lastY = $y;
            }
        }

        if ($guides) {
            self::drawGuides($drawBuff, $extends);
        }

        fwrite($f, self::writePng($drawBuff->buf, $drawBuff->width, $drawBuff->height));
    }
}

/**
 * Port of PngWriter.PngBuffer. $buf is a mutable RGBA byte string.
 */
final class PngBuffer
{
    public int $width;
    public int $height;
    public string $buf;
    public int $lineWidth = 3;
    public bool $fancy = true;

    private int $_red = 0;
    private int $_green = 0;
    private int $_blue = 0;
    private int $_alpha = 0;
    private float $_distanceFromBlack = 0;
    private float $_gradientShadeEnds = 0.65;
    private float $_gradientShadeEdge = 1.1;
    private float $_gradientShadeCenter = 1.55;
    private float $_gradientColorPosition1 = 0.40;
    private float $_gradientColorPosition2 = 0.50;
    private float $_gradientColorPosition3 = 0.70;

    public function __construct(int $width, int $height)
    {
        $this->width = (int) ($width + 3);
        $this->height = (int) ($height + 3);
        $this->buf = str_repeat("\x00", 4 * $this->width * $this->height);
    }

    public function modifyGradient(
        float $gradientShadeEnds = 0.65,
        float $gradientShadeEdge = 1.1,
        float $gradientShadeCenter = 1.55,
        float $gradientColorPosition1 = 0.40,
        float $gradientColorPosition2 = 0.50,
        float $gradientColorPosition3 = 0.70,
    ): void {
        $this->_gradientShadeEnds = $gradientShadeEnds;
        $this->_gradientShadeEdge = $gradientShadeEdge;
        $this->_gradientShadeCenter = $gradientShadeCenter;
        $this->_gradientColorPosition1 = $gradientColorPosition1;
        $this->_gradientColorPosition2 = $gradientColorPosition2;
        $this->_gradientColorPosition3 = $gradientColorPosition3;
    }

    public function setColor(int $r, int $g, int $b, int $a = 255): void
    {
        $this->_red = $r;
        $this->_green = $g;
        $this->_blue = $b;
        $this->_alpha = $a;
        $rmean = (int) ($r / 2);
        $this->_distanceFromBlack = sqrt(
            (((512 + $rmean) * $r * $r) >> 8) + 4 * $g * $g + (((767 - $rmean) * $b * $b) >> 8)
        );
    }

    public function gradient(float $positionInLine): float
    {
        /**
         * This function gives different value scales between 0 and 1 which are used to multiply
         * all the components of the color to create a darker value. This generally works save for
         * black which is already (0,0,0) and can't increase value.
         */
        if ($positionInLine <= $this->_gradientColorPosition1) {
            // start_of_grdient -> Position 1
            $fromShade = $this->_gradientShadeEnds;
            $toShade = $this->_gradientShadeEdge;
            $range = $this->_gradientColorPosition1 - 0; // Range of transition
            $amount = ($positionInLine - 0) * (1 / $range);
        } // light to extra_light
        elseif ($positionInLine <= $this->_gradientColorPosition2) {
            // Position 1 -> Position 2.
            $fromShade = $this->_gradientShadeEdge;
            $toShade = $this->_gradientShadeCenter;
            $range = $this->_gradientColorPosition2 - $this->_gradientColorPosition1;
            $amount = ($positionInLine - $this->_gradientColorPosition1) * (1 / $range);
        }
        // center of gradient
        // extra_light to light
        elseif ($positionInLine <= $this->_gradientColorPosition3) {
            // Position 2 -> Position 3
            $fromShade = $this->_gradientShadeCenter;
            $toShade = $this->_gradientShadeEdge;
            $range = $this->_gradientColorPosition3 - $this->_gradientColorPosition2;
            $amount = ($positionInLine - $this->_gradientColorPosition2) * (1 / $range);
        } // light to dark
        elseif ($positionInLine <= 1) {
            // Position 3 -> end_of_gradient
            $fromShade = $this->_gradientShadeEdge;
            $toShade = $this->_gradientShadeEnds;
            $range = 1 - $this->_gradientColorPosition3;
            $amount = ($positionInLine - $this->_gradientColorPosition3) * (1 / $range);
        } else {
            throw new \InvalidArgumentException("Did not occur within line.");
        }
        $v = $amount * ($toShade - $fromShade) + $fromShade;
        return max(min($v, 1.0), 0.0);
    }

    public function background(int $red, int $green, int $blue, int $alpha): void
    {
        $len = strlen($this->buf);
        for ($i = 0; $i < $len; $i += 4) {
            $this->buf[$i] = chr($red & 0xFF);
            $this->buf[$i + 1] = chr($green & 0xFF);
            $this->buf[$i + 2] = chr($blue & 0xFF);
            $this->buf[$i + 3] = chr($alpha & 0xFF);
        }
    }

    public function plot(int $x, int $y, ?float $v = null, ?int $a = null): void
    {
        /**
         * Plot a particular point in the canvas.
         * $v: value scale of particular color (0-1)
         * $a: alpha to set for this particular plot if not self.alpha
         */
        $a = $a !== null ? (int) $a : $this->_alpha;
        if ($v === null) {
            $v = 1.0;
        }
        $x += 1;
        $y += 1;
        $pos = ($this->width * $y) + $x;
        $idx = $pos * 4;
        if ($idx < 0 || $idx + 3 >= strlen($this->buf)) {
            return; // IndexError in Python: pass
        }
        $backgroundA = ord($this->buf[$idx + 3]);

        // get rgb and check if close to black and make off dark gray
        // this makes black have highlights
        if ($this->_distanceFromBlack < 15) {
            $r = 35;
            $g = 35;
            $b = 35;
            $r = $r * $v;
            $g = $g * $v;
            $b = $b * $v;
            // end of check and make gray
        } else {
            $r = $this->_red * $v;
            $g = $this->_green * $v;
            $b = $this->_blue * $v;
        }
        if (0 > $r) {
            $r = 0;
        }
        if (0 > $g) {
            $g = 0;
        }
        if (0 > $b) {
            $b = 0;
        }
        if ($r > 255) {
            $r = 255;
        }
        if ($g > 255) {
            $g = 255;
        }
        if ($b > 255) {
            $b = 255;
        }
        if ($backgroundA != 0 && $a != 255) {
            $sAlpha = $a / 255.0;
            $sBackgroundA = $backgroundA / 255.0;
            $oneMinusSalpha = 1 - $sAlpha;

            $backgroundR = ord($this->buf[$idx]);
            $backgroundG = ord($this->buf[$idx + 1]);
            $backgroundB = ord($this->buf[$idx + 2]);
            $r = $r * $sAlpha + $oneMinusSalpha * $backgroundR;
            $g = $g * $sAlpha + $oneMinusSalpha * $backgroundG;
            $b = $b * $sAlpha + $oneMinusSalpha * $backgroundB;
            $a = ($sAlpha + $oneMinusSalpha * $sBackgroundA) * 255;
        }
        $this->buf[$idx] = chr((int) $r & 0xFF);
        $this->buf[$idx + 1] = chr((int) $g & 0xFF);
        $this->buf[$idx + 2] = chr((int) $b & 0xFF);
        $this->buf[$idx + 3] = chr(((int) $a - 4) & 0xFF); // remove just a little opacity for background color tint show thru
    }

    public function drawLine(int $x0, int $y0, int $x1, int $y1): void
    {
        $dy = $y1 - $y0; // BRESENHAM LINE DRAW ALGORITHM
        $dx = $x1 - $x0;
        if ($dy < 0) {
            $dy = -$dy;
            $stepY = -1;
        } else {
            $stepY = 1;
        }
        $odx = abs($dx);
        $ody = abs($dy);
        if ($dx < 0) {
            $dx = -$dx;
            $stepX = -1;
        } else {
            $stepX = 1;
        }
        $i = 0;
        if ($dx > $dy) {
            $dy <<= 1; // dy is now 2*dy
            $dx <<= 1;
            $fraction = $dy - ($dx >> 1); // same as 2*dy - dx
            $this->lineForPoint($x0, $y0, false, $odx, $i);
            $i++;

            while ($x0 != $x1) {
                if ($fraction >= 0) {
                    $y0 += $stepY;
                    $fraction -= $dx; // same as fraction -= 2*dx
                }
                $x0 += $stepX;
                $fraction += $dy; // same as fraction += 2*dy
                $this->lineForPoint($x0, $y0, false, $odx, $i);
                $i++;
            }
        } else {
            $dy <<= 1; // dy is now 2*dy
            $dx <<= 1; // dx is now 2*dx
            $fraction = $dx - ($dy >> 1);
            $this->lineForPoint($x0, $y0, true, $ody, $i);
            $i++;
            while ($y0 != $y1) {
                if ($fraction >= 0) {
                    $x0 += $stepX;
                    $fraction -= $dy;
                }
                $y0 += $stepY;
                $fraction += $dx;
                $this->lineForPoint($x0, $y0, true, $ody, $i);
            }
        }
    }

    public function lineForPoint(int $x, int $y, bool $dy, int $maxPos, int $index): void
    {
        $w = $this->lineWidth;
        $left = $w >> 1;
        $right = $w - $left;
        if ($this->fancy && $maxPos > 0) {
            $v = $this->gradient($index / $maxPos);
        } else {
            $v = 1.0;
        }
        if ($dy) {
            for ($pos = -$left; $pos < $right; $pos++) {
                $this->plot($x + $pos, $y, $v);
            }
        } else {
            for ($pos = -$left; $pos < $right; $pos++) {
                $this->plot($x, $y + $pos, $v);
            }
        }
    }

    public function drawText(int $x, int $y, string $string, bool $rotate = false): void
    {
        $len = strlen($string);
        for ($ci = 0; $ci < $len; $ci++) {
            $c = $string[$ci];
            if (!isset(PngCharacters::CHARACTERS[$c])) {
                throw new \InvalidArgumentException("No glyph for character '{$c}'");
            }
            $m = PngCharacters::CHARACTERS[$c];
            $glyphW = count($m[0]);
            $glyphH = count($m);
            for ($cx = 0; $cx < $glyphW; $cx++) {
                for ($cy = 0; $cy < $glyphH; $cy++) {
                    $v = $m[$cy][$cx];
                    if ($v === 9) {
                        continue;
                    }
                    if ($rotate) {
                        $gx = $x + ($glyphH - $cy) + 1;
                        $gy = $y + $cx + 2;
                    } else {
                        $gx = $x + $cx + 2;
                        $gy = $y + $cy + 2;
                    }
                    $pos = ($this->width * $gy) + $gx;
                    $idx = $pos * 4;
                    if ($idx < 0 || $idx + 3 >= strlen($this->buf)) {
                        continue;
                    }
                    $a2 = (9.0 - $v) / 9.0;
                    $r = (1.0 - $a2) * ord($this->buf[$idx]);
                    $g = (1.0 - $a2) * ord($this->buf[$idx + 1]);
                    $b = (1.0 - $a2) * ord($this->buf[$idx + 2]);
                    $a1 = ord($this->buf[$idx + 3]) / 255.0;
                    $a = $a2 + $a1 * (1.0 - $a2);
                    $this->buf[$idx] = chr((int) $r & 0xFF);
                    $this->buf[$idx + 1] = chr((int) $g & 0xFF);
                    $this->buf[$idx + 2] = chr((int) $b & 0xFF);
                    $this->buf[$idx + 3] = chr((int) ($a * 255) & 0xFF);
                }
            }
            if ($rotate) {
                $y += 11;
            } else {
                $x += 11;
            }
        }
    }
}
