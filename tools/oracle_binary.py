"""Generate reference binary outputs from upstream Python.

Usage: python3 tools/oracle_binary.py <upstream> <outdir>
Deterministic: JEF date fixed via settings; patterns fully specify threads.
"""
import sys
from pathlib import Path

upstream = Path(sys.argv[1])
outdir = Path(sys.argv[2])
outdir.mkdir(parents=True, exist_ok=True)
sys.path.insert(0, str(upstream))

import pyembroidery
import pyembroidery.ColWriter as ColWriter
import pyembroidery.EdrWriter as EdrWriter
import pyembroidery.InfWriter as InfWriter
from test.pattern_for_tests import (
    get_big_pattern,
    get_shift_pattern,
    get_long_jump,
    get_simple_pattern,
)

patterns = {
    "big": get_big_pattern,
    "shift": get_shift_pattern,
    "longjump": get_long_jump,
    "simple": get_simple_pattern,
    # NOTE: get_simple_stop is excluded - it specifies no threads, so both
    # implementations invent *random* filler threads (byte-nondeterministic).
}

for name, maker in patterns.items():
    p = maker()
    pyembroidery.write_dst(p, str(outdir / f"{name}.dst"))
    pyembroidery.write_exp(p, str(outdir / f"{name}.exp"))
    pyembroidery.write_jef(p, str(outdir / f"{name}.jef"), {"date": "20240101000000"})
    pyembroidery.write_pes(p, str(outdir / f"{name}.pes"), {"version": "6"})
    pyembroidery.write_pes(p, str(outdir / f"{name}_v1.pes"), {"version": "1"})
    pyembroidery.write_pes(p, str(outdir / f"{name}_v6t.pes"), {"version": "6t"})
    pyembroidery.write_pes(p, str(outdir / f"{name}_v1t.pes"), {"version": "1t"})
    pyembroidery.write_pec(p, str(outdir / f"{name}.pec"))
    pyembroidery.write_vp3(p, str(outdir / f"{name}.vp3"))
    pyembroidery.write_u01(p, str(outdir / f"{name}.u01"))
    pyembroidery.write_xxx(p, str(outdir / f"{name}.xxx"))
    pyembroidery.write_tbf(p, str(outdir / f"{name}.tbf"))
    pyembroidery.EmbPattern.write_embroidery(pyembroidery.PmvWriter, p, str(outdir / f"{name}.pmv"))
    pyembroidery.EmbPattern.write_embroidery(ColWriter, p, str(outdir / f"{name}.col"))
    pyembroidery.EmbPattern.write_embroidery(EdrWriter, p, str(outdir / f"{name}.edr"))
    pyembroidery.EmbPattern.write_embroidery(InfWriter, p, str(outdir / f"{name}.inf"))
    pyembroidery.write_png(p, str(outdir / f"{name}.png"))
    pyembroidery.write_png(p, str(outdir / f"{name}_guides.png"), {"background": 0xFFFFFF, "linewidth": 2, "guides": True})

# extended DST header with metadata + threads (descriptions/catalog)
p = get_big_pattern()
p.metadata("name", "Extended Test")
p.metadata("author", "Tester")
p.metadata("copyright", "2024 Me")
pyembroidery.write_dst(p, str(outdir / "big_extended.dst"), {"version": "extended"})

print("wrote python binary reference outputs to", outdir)
