"""Compare oracle dumps from Python and PHP (tools/oracle_dump.py/.php).

Usage: python3 tools/oracle_compare.py py.json php.json
Exits 1 with a diff report on mismatch. Thread colors are only compared
when the source pattern actually specified threads (otherwise upstream
invents a random filler thread, which legitimately differs per run).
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


for pname in sorted(py_data):
    for sname in sorted(py_data[pname]):
        a = py_data[pname][sname]
        b = php_data[pname][sname]
        sa, sb = a["stitches"], b["stitches"]
        if len(sa) != len(sb):
            failures.append(f"{pname}/{sname}: stitch count py={len(sa)} php={len(sb)}")
            continue
        bad = 0
        for i, (x, y) in enumerate(zip(sa, sb)):
            if x[2] != y[2] or not close(x[0], y[0]) or not close(x[1], y[1]):
                if bad < 3:
                    failures.append(f"{pname}/{sname}: stitch[{i}] py={x} php={y}")
                bad += 1
        if bad:
            failures.append(f"{pname}/{sname}: {bad} stitch mismatches total")
        # Only compare the specified-thread prefix; entries beyond the
        # source threadlist are random filler in BOTH implementations.
        n_spec = a["source_thread_count"]
        if n_spec > 0 and a["thread_colors"][:n_spec] != b["thread_colors"][:n_spec]:
            failures.append(
                f"{pname}/{sname}: thread colors py={a['thread_colors'][:n_spec]} php={b['thread_colors'][:n_spec]}"
            )
        if len(a["thread_colors"]) != len(b["thread_colors"]):
            failures.append(
                f"{pname}/{sname}: thread count py={len(a['thread_colors'])} php={len(b['thread_colors'])}"
            )

if failures:
    print("ORACLE MISMATCHES:")
    for f in failures:
        print(" -", f)
    sys.exit(1)
print("ORACLE MATCH: all patterns/settings identical")
