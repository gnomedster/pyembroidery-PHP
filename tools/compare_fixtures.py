"""Compare canonical fixture dumps from Python and PHP readers.

Usage: python3 tools/compare_fixtures.py py.json php.json
Thread colors are ignored for jpx (upstream invents random colors there).
"""
import json
import sys
from pathlib import Path

py_data = json.loads(Path(sys.argv[1]).read_text())
php_data = json.loads(Path(sys.argv[2]).read_text())
EPS = 1e-6
failures = []


def close(a, b):
    return abs(float(a) - float(b)) <= EPS


for name in sorted(py_data):
    a, b = py_data[name], php_data.get(name)
    if b is None:
        failures.append(f"{name}: missing in php dump")
        continue
    if name.endswith(".art"):
        # Upstream has no ART reader at all (returned None); the PHP
        # reader is an intentional extension, verified by PHP tests.
        if "error" in a and "error" not in b:
            print(f"{name}: upstream has no ART reader (expected); PHP reads it")
            continue
    if "error" in a or "error" in b:
        if ("error" in a) != ("error" in b):
            failures.append(f"{name}: error mismatch py={a.get('error')} php={b.get('error')}")
        else:
            print(f"{name}: both error ({a['error']} | {b['error']})")
        continue
    sa, sb = a["stitches"], b["stitches"]
    if len(sa) != len(sb):
        failures.append(f"{name}: stitch count py={len(sa)} php={len(sb)} py={sa} php={sb}")
        continue
    for i, (x, y) in enumerate(zip(sa, sb)):
        if x[2] != y[2] or not close(x[0], y[0]) or not close(x[1], y[1]):
            failures.append(f"{name}: stitch[{i}] py={x} php={y}")
            break
    ignore_color = name.startswith("jpx")
    ta, tb = a["threads"], b["threads"]
    if len(ta) != len(tb):
        failures.append(f"{name}: thread count py={len(ta)} php={len(tb)} py={ta} php={tb}")
    else:
        for i, (x, y) in enumerate(zip(ta, tb)):
            xx = x[1:] if ignore_color else x
            yy = y[1:] if ignore_color else y
            if xx != yy:
                failures.append(f"{name}: thread[{i}] py={x} php={y}")
                break
    if a["extras"] != b["extras"]:
        failures.append(f"{name}: extras py={a['extras']} php={b['extras']}")

if failures:
    print("FIXTURE MISMATCHES:")
    for f in failures:
        print(" -", f)
    sys.exit(1)
print(f"FIXTURES MATCH: {len(py_data)} fixtures identical")
