# pyembroidery-php

A native **PHP 8.5+** port of [pyembroidery](https://github.com/EmbroidePy/pyembroidery)
(MIT), the library for reading and writing embroidery files. This port was
produced file-by-file from upstream `main` at commit `c16d1b4` (pyembroidery
1.5.1) and is verified byte-for-byte against the Python implementation for
every writable format (see [Verification](#verification)).

- Standalone `EmbPattern` model: absolute `[x, y, command]` stitches in
  1/10 mm units (+y down), a threadlist, and a metadata extras dict.
- Readers and writers for **50 registered formats** (47 readers, 19 writers),
  including the mandated PES, DST, EXP, JEF and VP3, plus U01, PEC, XXX, TBF,
  PMV, G-code, CSV, JSON, SVG, PNG, TXT and the COL/EDR/INF colour formats.
- The full middle-level encoder (thread-change sequencing, tie-on/tie-off,
  long-stitch and sequin contingencies, inline matrix commands).
- No runtime dependencies beyond PHP itself (no Composer packages required
  by the library code). `ext-zlib` is needed only for PNG writing;
  `ext-mbstring` is used for UTF-16 string handling (VP3/PES).

## Requirements

- PHP **>= 8.5** (developed and tested on PHP 8.5.13)

## Installation

As a path dependency / vendored copy in your project:

```json
{
    "repositories": [{"type": "path", "url": "../pyembroidery-PHP"}],
    "require": {"embroidepy/pyembroidery-php": "*"}
}
```

or simply clone this repository and point Composer's PSR-4 autoloader at
`src/` (`PyEmbroidery\` → `src/`).

## Quick start

```php
<?php
use PyEmbroidery\EmbPattern;
use PyEmbroidery\PyEmbroidery;

// Compose a pattern
$pattern = new EmbPattern();
$pattern->addBlock([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]], "red");
$pattern->addBlock([[200, 200], [200, 300], [300, 300]], "#0000ff");

// Write (extension selects the writer; the encoder normalizes per-format)
PyEmbroidery::writeDst($pattern, "square.dst");
$pattern->write("square.pes", ["version" => "6"]);

// Read back
$loaded = PyEmbroidery::readDst("square.dst");
echo $loaded->countStitches(), " stitches\n";
foreach ($loaded->threadlist as $thread) {
    echo $thread->hexColor(), "\n";
}

// Convert between formats
PyEmbroidery::convert("square.dst", "square.jef");
```

Streams are accepted anywhere a filename is: pass an open PHP stream
resource (e.g. `fopen('php://temp', 'r+b')`) instead of a path.

## Python → PHP API mapping

The port mirrors upstream names in camelCase. Key differences forced by PHP:

| Python | PHP |
|---|---|
| `pyembroidery.read_dst(f)` / `write_dst(p, f)` | `PyEmbroidery::readDst($f)` / `PyEmbroidery::writeDst($p, $f)` (all formats; also `EmbPattern::readDst(...)` etc.) |
| `pyembroidery.read(file)` / `write(p, file)` / `convert(a, b)` | `PyEmbroidery::read/write/convert` (extension dispatch) |
| `pattern += "red"`, `pattern += other`, `pattern += (0,0), ...` | `$pattern->add("red")`, `$pattern->add($other)`, `$pattern->add([[0,0], ...])` — PHP cannot overload `+=` on objects, so `add()` (in-place, like `__iadd__`) and `plus()` (copy + merge, like `__add__`) are provided |
| `pattern[0]`, `pattern['name'] = 'x'` | Same — `ArrayAccess` (stitch / metadata) |
| `len(pattern)`, iteration | `Countable`, `IteratorAggregate` |
| stitches are `[x, y, cmd]` lists | `EmbStitch` objects with public `$x/$y/$command` plus `ArrayAccess` (`$stitch[2]`), so generator mutations like upstream (`$stitch[2] = NO_COMMAND`) still work |
| settings `dict` | `array<string, mixed>` settings with identical keys/defaults |
| generators (`get_as_stitchblock()` …) | PHP generators (`getAsStitchblock()` …) |
| `EmbThread("red")`, `.set({...})`, named colours | Same — `new EmbThread("red")`, `->set([...])`, X11/CSS names generated from upstream tables |
| `pattern.add_block(points, "red")` | `$pattern->addBlock($points, "red")` (list of `[x, y, cmd?]`, flat numeric lists and `EmbStitch` objects supported; Python `complex` points have no PHP equivalent and are dropped) |

Settings worth knowing: `max_stitch`, `max_jump`, `full_jump`, `round`,
`needle_count`, `thread_change_command`, `long_stitch_contingency`,
`sequin_contingency`, `tie_on`, `tie_off`, `explicit_trim`, `writes_speeds`,
`translate`, `scale`, `rotate`, `version`, `encode` — plus writer-specific
keys (`trim_at`, `trims`, `trim_distance`, `clipping`, `date`, `background`,
`linewidth`, `guides`, `fancy`, `mimic`, `pes version` \[deprecated]).

## Formats

Registry: `EmbPattern::supportedFormats()` (50 entries with descriptions,
extensions, versions and options, mirroring upstream).

- **Write:** pes (v1/v6/1t/6t), dst (default/extended), exp, jef, vp3, u01,
  pec, xxx, tbf, pmv, col, edr, inf, csv (default/delta/full), json, txt,
  gcode, svg, png
- **Read:** all of the above that have readers upstream (47), plus the
  long-tail machine formats 10o, 100, bro, dat (Barudan + Sunstar), dsb,
  dsz, emd, exy, fxy, gt, hus (via `EmbCompress`), inb, jpx, ksm, max, mit,
  new, pcd, pcm, pcq, pcs, phb, phc, sew, shv, spx, stc, stx, tap, zhs, zxy.

## Verification

This port is tested against the Python implementation, not just against
itself:

```bash
php tests/run.php    # 259 assertions: core, encoder, every writable format round-trip
```

Oracle tooling in `tools/` (requires a Python checkout of upstream):

```bash
# 1. Normalized-pattern equality (encoder): 9 patterns x 6 settings
python3 tools/oracle_dump.py <upstream> /tmp/py.json
php tools/oracle_dump.php /tmp/php.json
python3 tools/oracle_compare.py /tmp/py.json /tmp/php.json

# 2. Byte equality for every writable format (fixed JEF date, full threads)
python3 tools/oracle_binary.py <upstream> /tmp/pybin
php tools/oracle_binary.php /tmp/phpbin   # then diff the two directories

# 3. Text formats (CSV/JSON/TXT/GCODE/SVG/GenericWriter) byte equality
python3 tools/oracle_formats.py <upstream> /tmp/pyfmt
php tools/oracle_formats.php /tmp/phpfmt

# 4. Read-only formats: synthetic fixtures (tools/make_fixtures.py builds
#    minimal files by inverting each reader; both readers must agree)
python3 tools/make_fixtures.py <upstream> /tmp/fixtures
python3 tools/read_fixtures.py <upstream> /tmp/fixtures /tmp/fix_py.json
php tools/read_fixtures.php /tmp/fixtures /tmp/fix_php.json
python3 tools/compare_fixtures.py /tmp/fix_py.json /tmp/fix_php.json
```

Current status: all oracle comparisons pass — normalized patterns identical,
writable-format files byte-identical, all 32 synthetic read-only fixtures
identical. Two upstream-inherent nondeterminisms to be aware of:

- Patterns without enough threads get *random* filler threads in both
  implementations (by design upstream), so bytes differ run-to-run there.
- For very large PNGs the DEFLATE stream can differ between zlib builds
  (Python's zlib vs PHP's) while the decoded pixels are identical.

Data tables (named colours, thread charts for JEF/PEC/SEW/SHV/HUS, PEC blank
graphic, PNG glyphs) are generated from upstream by `tools/generate_data.py`
— regenerate after bumping the pinned upstream commit rather than editing
the generated files by hand.

## Intentional deviations / preserved upstream quirks

- `pattern += x` → `$pattern->add($x)` (language limitation, see table).
- `DatReader` Barudan needle records call the non-existent
  `needle_out()` upstream (AttributeError in Python); preserved as a hard
  error here.
- Several upstream bugs are preserved deliberately for byte parity, e.g.
  `getPatternMergeJumps()` never resets its break flag, `PecGraphics::clear()`
  is a no-op, PES/PEC duplicate-colour→STOP interpolation, and
  `buildUniquePalette()` iterates threads in **CPython `set()` order**
  (reproduced exactly by `src/PythonSet.php` — this decides which chart
  colour wins when two threads map to the same nearest chart entry).
- `ArtReader` is an empty stub, exactly as upstream (its code is entirely
  commented out upstream and it is not in the format registry).

## License

MIT — see `LICENSE` and `NOTICE.md`.
