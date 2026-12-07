<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/SvgWriter.py.
 * Serializes in the same attribute order / empty-element form as
 * Python's xml.etree.ElementTree.write().
 */
final class SvgWriter
{
    public const int SEQUIN_CONTINGENCY = EmbConstant::CONTINGENCY_SEQUIN_STITCH;
    // technically I could use svg to draw a sequin as a 2 element circle path.
    public const bool FULL_JUMP = false; // just drops all jumps anyway.
    public const float MAX_JUMP_DISTANCE = INF;
    public const float MAX_STITCH_DISTANCE = INF;

    private const string NAME_SVG = "svg";
    private const string ATTR_VERSION = "version";
    private const string VALUE_SVG_VERSION = "1.1";
    private const string ATTR_XMLNS = "xmlns";
    private const string VALUE_XMLNS = "http://www.w3.org/2000/svg";
    private const string ATTR_XMLNS_LINK = "xmlns:xlink";
    private const string VALUE_XLINK = "http://www.w3.org/1999/xlink";
    private const string ATTR_XMLNS_EV = "xmlns:ev";
    private const string VALUE_XMLNS_EV = "http://www.w3.org/2001/xml-events";
    private const string ATTR_WIDTH = "width";
    private const string ATTR_HEIGHT = "height";
    private const string ATTR_VIEWBOX = "viewBox";
    private const string NAME_PATH = "path";
    private const string ATTR_DATA = "d";
    private const string ATTR_FILL = "fill";
    private const string ATTR_STROKE = "stroke";
    private const string ATTR_STROKE_WIDTH = "stroke-width";
    private const string VALUE_NONE = "none";

    public static function createSvgDom(EmbPattern $pattern): string
    {
        $extends = $pattern->bounds();
        $width = $extends[2] - $extends[0];
        $height = $extends[3] - $extends[1];
        $viewbox = PyStr::format($extends[0]) . " " . PyStr::format($extends[1]) . " " . PyStr::format($width) . " " . PyStr::format($height);

        $attrs = [
            self::ATTR_VERSION => self::VALUE_SVG_VERSION,
            self::ATTR_XMLNS => self::VALUE_XMLNS,
            self::ATTR_XMLNS_LINK => self::VALUE_XLINK,
            self::ATTR_XMLNS_EV => self::VALUE_XMLNS_EV,
            self::ATTR_WIDTH => PyStr::format($width),
            self::ATTR_HEIGHT => PyStr::format($height),
            self::ATTR_VIEWBOX => $viewbox,
        ];

        $paths = [];
        foreach ($pattern->getAsStitchblock() as [$block, $thread]) {
            $data = "M";
            foreach ($block as $stitch) {
                $data .= " " . PyStr::format($stitch->x) . "," . PyStr::format($stitch->y);
            }
            $pathAttrs = [
                self::ATTR_DATA => $data,
                self::ATTR_FILL => self::VALUE_NONE,
                self::ATTR_STROKE => $thread->hexColor(),
                self::ATTR_STROKE_WIDTH => "3",
            ];
            $paths[] = $pathAttrs;
        }

        $openAttrs = self::attrsToString($attrs);
        if (count($paths) === 0) {
            return "<" . self::NAME_SVG . $openAttrs . " />";
        }
        $xml = "<" . self::NAME_SVG . $openAttrs . ">";
        foreach ($paths as $pathAttrs) {
            $xml .= "<" . self::NAME_PATH . self::attrsToString($pathAttrs) . " />";
        }
        $xml .= "</" . self::NAME_SVG . ">";
        return $xml;
    }

    /** @param array<string, string> $attrs */
    private static function attrsToString(array $attrs): string
    {
        $s = "";
        foreach ($attrs as $name => $value) {
            $s .= " " . $name . '="' . self::escapeAttr($value) . '"';
        }
        return $s;
    }

    private static function escapeAttr(string $value): string
    {
        return str_replace(
            ["&", "<", ">", '"'],
            ["&amp;", "&lt;", "&gt;", "&quot;"],
            $value
        );
    }

    /**
     * Writes an svg file of the stitchblocks.
     *
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function write(EmbPattern $pattern, $f, ?array $settings = null): void
    {
        WriteHelper::writeStringUtf8($f, self::createSvgDom($pattern));
    }
}
