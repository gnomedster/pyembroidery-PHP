"""Dump normalized patterns from upstream pyembroidery as canonical JSON.

Usage: python3 tools/oracle_dump.py <upstream-checkout> <out.json>
"""
import json
import sys
from pathlib import Path

upstream = Path(sys.argv[1])
out_path = Path(sys.argv[2])
sys.path.insert(0, str(upstream))

import pyembroidery
from test.pattern_for_tests import (
    get_big_pattern,
    get_shift_pattern,
    get_shift_pattern_needles,
    get_small_shift_pattern_needles,
    get_shift_stop_pattern,
    get_simple_stop,
    get_long_jump,
    get_simple_pattern,
    get_fractal_pattern,
)

PATTERNS = {
    "big": get_big_pattern,
    "shift": get_shift_pattern,
    "shift_needles": get_shift_pattern_needles,
    "small_shift_needles": get_small_shift_pattern_needles,
    "shift_stop": get_shift_stop_pattern,
    "simple_stop": get_simple_stop,
    "long_jump": get_long_jump,
    "simple": get_simple_pattern,
    "fractal": get_fractal_pattern,
}

SETTINGS = {
    "default": {},
    "dst_like": {"max_stitch": 121, "max_jump": 121},
    "full_round": {"max_stitch": 121, "max_jump": 121, "full_jump": True, "round": True},
    "needle_set": {
        "max_stitch": 121,
        "max_jump": 121,
        "thread_change_command": pyembroidery.NEEDLE_SET,
        "needle_count": 3,
    },
    "sew_to": {
        "max_stitch": 121,
        "max_jump": 121,
        "long_stitch_contingency": pyembroidery.CONTINGENCY_LONG_STITCH_SEW_TO,
    },
    "tie": {
        "max_stitch": 121,
        "max_jump": 121,
        "tie_on": pyembroidery.CONTINGENCY_TIE_ON_THREE_SMALL,
        "tie_off": pyembroidery.CONTINGENCY_TIE_OFF_THREE_SMALL,
    },
}

result = {}
for pname, maker in PATTERNS.items():
    result[pname] = {}
    for sname, settings in SETTINGS.items():
        pattern = maker()
        normalized = pattern.get_normalized_pattern(dict(settings))
        result[pname][sname] = {
            "stitches": [[s[0], s[1], s[2]] for s in normalized.stitches],
            "thread_colors": [t.color & 0xFFFFFF for t in normalized.threadlist],
            "source_thread_count": len(pattern.threadlist),
        }

out_path.write_text(json.dumps(result))
print("wrote", out_path)
