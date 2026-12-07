"""Read all synthetic fixtures with upstream pyembroidery; dump canonical JSON.

Usage: python3 tools/read_fixtures.py <upstream> <fixtures-dir> <out.json>
"""
import json
import sys
from pathlib import Path

upstream = Path(sys.argv[1])
fixtures_dir = Path(sys.argv[2])
out_path = Path(sys.argv[3])
sys.path.insert(0, str(upstream))

import pyembroidery

result = {}
for path in sorted(fixtures_dir.iterdir()):
    try:
        pattern = pyembroidery.read(str(path))
        if pattern is None:
            result[path.name] = {"error": "returned None"}
            continue
        extras = {
            k: v for k, v in pattern.extras.items()
            if isinstance(v, (str, int, float)) and not k.startswith("pec_graphic")
        }
        result[path.name] = {
            "stitches": [[s[0], s[1], s[2]] for s in pattern.stitches],
            "threads": [
                [t.color & 0xFFFFFF, t.description, t.catalog_number, t.brand, t.chart]
                for t in pattern.threadlist
            ],
            "extras": extras,
        }
    except Exception as e:  # noqa: BLE001 - record for comparison
        result[path.name] = {"error": f"{type(e).__name__}: {e}"}

out_path.write_text(json.dumps(result))
print("wrote", out_path)
