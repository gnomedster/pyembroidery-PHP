"""Generate reference outputs from upstream Python for text formats.

Usage: python3 tools/oracle_formats.py <upstream> <outdir>
"""
import sys
from pathlib import Path

upstream = Path(sys.argv[1])
outdir = Path(sys.argv[2])
outdir.mkdir(parents=True, exist_ok=True)
sys.path.insert(0, str(upstream))

import pyembroidery
from pyembroidery import GenericWriter
from test.pattern_for_tests import get_big_pattern, get_fractal_pattern, get_simple_pattern

big = get_big_pattern()
simple = get_simple_pattern()

pyembroidery.write_csv(big, str(outdir / "big.csv"))
pyembroidery.write_csv(big, str(outdir / "big_delta.csv"), {"version": "delta"})
pyembroidery.write_csv(big, str(outdir / "big_full.csv"), {"version": "full"})
pyembroidery.write_csv(big, str(outdir / "big_encoded.csv"), {"encode": True})
pyembroidery.write_json(simple, str(outdir / "simple.json"))
pyembroidery.write_json(big, str(outdir / "big.json"))
pyembroidery.write_txt(simple, str(outdir / "simple.txt"))
pyembroidery.write_txt(simple, str(outdir / "simple_mimic.txt"), {"mimic": True})
pyembroidery.write_gcode(simple, str(outdir / "simple.gcode"))
pyembroidery.write_gcode(big, str(outdir / "big.gcode"))
pyembroidery.write_svg(simple, str(outdir / "simple.svg"))
pyembroidery.write_svg(big, str(outdir / "big.svg"))

# GenericWriter gcode-dict case from upstream test_generic.py
gcode_writer_dict = {
    "scale": (-0.1, -0.1),
    "pattern_start": "(STITCH_COUNT: {stitch_total})\n"
    "(THREAD_COUNT: {color_change_count})\n"
    "(EXTENTS_LEFT: {extents_left:.3f})\n"
    "(EXTENTS_TOP: {extends_top:.3f})\n"
    "(EXTENTS_RIGHT: {extends_right:.3f})\n"
    "(EXTENTS_BOTTOM: {extends_bottom:.3f})\n"
    "(EXTENTS_WIDTH: {extends_width:.3f})\n"
    "(EXTENTS_HEIGHT: {extends_height:.3f})\n"
    "(COMMAND_STITCH: {stitch_count})\n"
    "(COMMAND_COLOR_CHANGE: {color_change_count})\n"
    "(COMMAND_TRIM: {trim_count})\n"
    "(COMMAND_STOP: {stop_count})\n"
    "(COMMAND_END: {end_count})\n",
    "metadata_entry": "({metadata_key}: {metadata_value})\n",
    "thread_entry": "(Thread{thread_index}: {thread_color} {thread_description} {thread_brand} {thread_catalog_number})\n",
    "stitch": "G00 X{x:.3f} Y{y:.3f}\nG00 Z{z:.1f}\n",
    "color_change": "M00\n",
    "stop": "M00\n",
    "end": "M30\n",
}
pattern = get_fractal_pattern()
pattern.fix_color_count()
pyembroidery.EmbPattern.write_embroidery(GenericWriter, pattern, str(outdir / "fractal_generic.gcode"), dict(gcode_writer_dict))

print("wrote python reference outputs to", outdir)
