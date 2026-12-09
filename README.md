# pyembroidery-php

A native **PHP 8.5+** port of [pyembroidery](https://github.com/EmbroidePy/pyembroidery)
(MIT), the library for reading and writing embroidery files. This port was
produced file-by-file from upstream `main` at commit `c16d1b4` (pyembroidery
1.5.1), then improved: known upstream bugs are fixed rather than replicated,
and missing/stub functionality is implemented (see
[Fixes and extensions over upstream](#fixes-and-extensions-over-upstream)).

- Standalone `EmbPattern` model: absolute `[x, y, command]` stitches in
  1/10 mm units (+y down), a threadlist, and a metadata extras dict.
- Readers and writers for **51 registered formats** (48 readers, 20 writers),
  including the mandated PES, DST, EXP, JEF and VP3, plus U01, PEC, XXX, TBF,
  PMV, HUS, ART (read), G-code, CSV, JSON, SVG, PNG, TXT and the
  COL/EDR/INF colour formats.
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

Registry: `EmbPattern::supportedFormats()` (51 entries with descriptions,
extensions, versions and options, mirroring upstream, plus `art`).

- **Write:** pes (v1/v6/1t/6t), dst (default/extended), exp, jef, vp3, u01,
  pec, xxx, tbf, pmv, hus, col, edr, inf, csv (default/delta/full), json, txt,
  gcode, svg, png
- **Read:** all of the above that have readers upstream (47), plus the
  long-tail machine formats 10o, 100, bro, dat (Barudan + Sunstar), dsb,
  dsz, emd, exy, fxy, gt, hus (via `EmbCompress`), inb, jpx, ksm, max, mit,
  new, pcd, pcm, pcq, pcs, phb, phc, sew, shv, spx, stc, stx, tap, zhs, zxy,
  and art (Bernina, CFB container reader - see Fixes).

## Verification

This port is tested against the Python implementation, not just against
itself:

```bash
php tests/run.php    # 390 assertions: core, encoder, every writable format round-trip, upstream-bug regression tests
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
all 34 synthetic read-only fixtures identical, and writable-format files
byte-identical **except** for the intentional improvements listed under
[Fixes and extensions](#fixes-and-extensions-over-upstream) (PEC/PES palette
bytes can differ by a chart-entry swap; `EmbCompress::compress()` output
differs from upstream's stub bytes while remaining readable by upstream's
own `expand()`; filler-thread colour/description). For very large PNGs the
DEFLATE stream can differ between zlib builds (Python's zlib vs PHP's)
while the decoded pixels are identical.

Data tables (named colours, thread charts for JEF/PEC/SEW/SHV/HUS, PEC blank
graphic, PNG glyphs) are generated from upstream by `tools/generate_data.py`
— regenerate after bumping the pinned upstream commit rather than editing
the generated files by hand.

## Fixes and extensions over upstream

Upstream bugs are **fixed**, not replicated. Regression tests live in
`tests/test_fixes.php`.

- **DatReader**: Barudan needle records called the non-existent
  `needle_out()` (crash in Python); now emits `needleChange()`.
- **EmbCompress::compress()**: upstream is a stub (header + raw bytes)
  whose output does not round-trip through its own `expand()`. Now a
  real Huffman/LZ77 encoder producing streams that upstream's Python
  `expand()` also decodes. Corrupt-stream guards added to the decoder
  (clear exceptions instead of warnings/garbage).
- **HusWriter** (new): upstream issue #80 - HUS was read-only. The
  writer is the exact inverse of `HusReader` (verified readable by
  Python's upstream `HusReader`).
- **ArtReader** (new, working): upstream is a commented-out stub. Now a
  pure-PHP MS-CFB reader (`CompoundFileReader`: regular + mini streams)
  that extracts the `Contents` stream, unswizzles (`rol1(byte^0xD2)`),
  inflates it losslessly into `extras['art_contents']` (base64;
  `ArtReader::getContentsBytes()`), and extracts the DST-triplet stitch
  section when present. Registered for `art` + numbered extensions
  (`art42`…`art90`). The ART object model itself remains undocumented
  upstream and is not decoded.
- **GenericWriter**: `metadata_entry` loop fixed (it treated values as
  keys); documented `stitch_first`/`stitch_last` templates implemented.
- **EmbPattern**: `addPattern()` sy-only scale typo fixed (`sx or sx`);
  `getPatternMergeJumps()` resets its break flag (was first-run-only);
  raw-vs-masked command comparisons in `getPatternInterpolateTrim()`,
  encoder lookahead/tie-on/tie-off, PEC graphics and PMV counting fixed.
- **Determinism**: filler threads are black `Filler` instead of random;
  `getUniqueThreadlist()`/`buildUniquePalette()` use documented
  first-seen order instead of CPython `set()` hash order (PEC/PES chart
  bytes may therefore differ from upstream by a swapped chart entry);
  JPX placeholder threads are deterministic.
- **PecGraphics**: `clear()` actually clears (by reference);
  `create()` ceils the byte stride.
- **PecReader**: design name stored under canonical `name` (was `Name`,
  silently lost on conversion).
- **Extension dispatch**: aliases declared in the registry now resolve
  (`u00`/`u02`, `e00`…, `nc`, `art80`, …) on both read and write;
  upstream matched only the primary extension.
- **Robustness**: HUS/PCM chart indexes wrap modulo the chart instead
  of crashing; XXX reader stops on uncaught controls instead of
  desyncing; TBF CT0 writes double-digit needles as decimal (10-15 no
  longer collapse to needle 1).

A second audit pass (independent bug hunt with reproduced probes) added:

- **Corrupt-count safety**: JEF/HUS readers stop at EOF in the colour
  table instead of looping on a crafted count (was: minutes of CPU and
  gigabytes of RAM for a 150-byte file); JEF `date` setting validated
  to exactly 14 chars so the writer cannot produce unreadable files.
- **Settings coercion**: encoder settings accept booleans/numerics as
  Python does (`tie_on: true` no longer raises `TypeError`); invalid
  hex colours and unsupported PES versions fail cleanly (no warnings,
  no silent 0-byte files).
- **ArrayAccess**: `$pattern[] = …` appends, negative indexes address
  from the end, sparse assignment throws (was: PHP 8.5 deprecation +
  silent overwrite).
- **Non-ASCII text**: VP3/PES/PEC/INF length prefixes are byte counts
  and fixed label fields truncate by bytes — multibyte names and thread
  descriptions no longer corrupt files (ASCII output unchanged).
- **Embedded streams**: readers/writers honour non-zero stream offsets
  (DST 512-byte header block, JEF/HUS/PES and other absolute-seek
  readers are base-relative; PES disambiguates its PEC-block pointer
  by peeking for `LA:`).
- **Empty patterns**: JEF writer no longer crashes stitch-less
  patterns; PEC reader handles the `0xFF` no-colours sentinel (was:
  256 phantom threads).
- **Direct-writer safety**: PEC emits its `FF 00` terminator when END
  is missing; DST/EXP/PEC no longer advance the tracked needle
  position for displacement-less TRIM/colour-change records; DST
  drops SLOW/FAST instead of emitting phantom zero stitches and caps
  its header (long names/extended lines) inside 512 bytes.
- **Reuse safety**: `EmbEncoder` and `EmbCompress` reset run state per
  call; GenericWriter always flushes block/colour/document end
  templates; its `format_map` now handles Python zero-pad/sign/
  precision/centring spec semantics.

Known remaining limitation: the PC-family readers (PCD/PCM/PCQ/PCS) are
inherited from upstream's own unverified copies (the upstream maintainer
notes the size/record layout was never validated against Wilcom-produced
files, and no sample or legible spec is available to us), so they are
best-effort. Everything else is fixture- or oracle-verified.

One API deviation remains language-forced: `pattern += x` becomes
`$pattern->add($x)` / `$pattern->plus($other)` (see table above).

## License

MIT — see `LICENSE` and `NOTICE.md`.
