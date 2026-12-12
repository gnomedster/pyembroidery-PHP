# pyembroidery-php

This is a native PHP library for reading and writing machine embroidery files. It is a complete port of [pyembroidery](https://github.com/EmbroidePy/pyembroidery) from Python. It supports formats including DST, PES, EXP, JEF and VP3, and each format has a matching reader or writer where upstream provides one.

I am the lead developer at [Oowia Print On Demand](https://www.oowia.com). I have used open source software for many years and contributed very little back. AI tools now save me enough time on routine work that I have started spending weekends porting useful projects to PHP. This library is one of those projects.

The port follows upstream commit `c16d1b4`, which is pyembroidery 1.5.1. I kept the upstream structure where it made sense. I also changed places where the Python code had bugs or unfinished features. Those changes are listed under [Differences from upstream](#differences-from-upstream).

## Requirements

- PHP 8.5 or later. Development and testing used PHP 8.5.13.
- `ext-zlib` for PNG writing and ART decompression.
- `ext-mbstring` for UTF-16 handling in VP3 and PES files.

The library itself has no Composer dependencies.

## Installation

Add the repository as a path dependency:

```json
{
    "repositories": [{"type": "path", "url": "../pyembroidery-PHP"}],
    "require": {"embroidepy/pyembroidery-php": "*"}
}
```

You can also clone the repository and point a PSR-4 autoloader at `src/`. The namespace is `PyEmbroidery\`.

## Getting started

```php
<?php
use PyEmbroidery\EmbPattern;
use PyEmbroidery\PyEmbroidery;

$pattern = new EmbPattern();
$pattern->addBlock([[0, 0], [0, 100], [100, 100], [100, 0], [0, 0]], "red");
$pattern->addBlock([[200, 200], [200, 300], [300, 300]], "#0000ff");

PyEmbroidery::writeDst($pattern, "square.dst");
$pattern->write("square.pes", ["version" => "6"]);

$loaded = PyEmbroidery::readDst("square.dst");
echo $loaded->countStitches(), " stitches\n";

foreach ($loaded->threadlist as $thread) {
    echo $thread->hexColor(), "\n";
}

PyEmbroidery::convert("square.dst", "square.jef");
```

A filename or an open stream can be passed to the read and write methods. Streams are useful when a generated file needs to stay in memory.

## API differences from Python

Most method names follow upstream, converted from snake_case to camelCase.

| Python | PHP |
|---|---|
| `pyembroidery.read_dst(f)` and `write_dst(p, f)` | `PyEmbroidery::readDst($f)` and `PyEmbroidery::writeDst($p, $f)` |
| `pyembroidery.read(file)`, `write(p, file)` and `convert(a, b)` | `PyEmbroidery::read()`, `write()` and `convert()` |
| `pattern += "red"` | `$pattern->add("red")` |
| `pattern += other_pattern` | `$pattern->add($other)` to change the pattern in place, or `$pattern->plus($other)` for a merged copy |
| `pattern[0]` and `pattern["name"] = "x"` | Array access works the same way in PHP |
| `len(pattern)` and iteration | `Countable` and `IteratorAggregate` |
| Stitches stored as `[x, y, cmd]` lists | `EmbStitch` objects with public `$x`, `$y` and `$command` properties. Array access is also supported. |
| Settings passed as a dict | Settings passed as an associative array |
| Generators | PHP generators |
| `EmbThread("red")` and `thread.set({...})` | `new EmbThread("red")` and `$thread->set([...])` |
| `pattern.add_block(points, "red")` | `$pattern->addBlock($points, "red")` |

Points can be supplied as `[x, y]` arrays, `[x, y, command]` arrays, or `EmbStitch` objects. Python complex numbers have no equivalent in PHP and are not supported.

Common encoder settings include `max_stitch`, `max_jump`, `full_jump`, `round`, `needle_count`, `thread_change_command`, `long_stitch_contingency`, `sequin_contingency`, `tie_on`, `tie_off`, `explicit_trim`, `writes_speeds`, `translate`, `scale`, `rotate`, `version` and `encode`. Writers also accept format-specific settings such as `date`, `trim_at`, `trim_distance`, `background` and `linewidth`.

## Supported formats

`EmbPattern::supportedFormats()` returns the full registry. It contains 51 formats.

Writers are provided for PES, DST, EXP, JEF, VP3, U01, PEC, XXX, TBF, PMV, HUS, COL, EDR, INF, CSV, JSON, TXT, G-code, SVG and PNG.

Readers cover those formats where upstream has a reader. The PHP port also reads the long-tail machine formats 10o, 100, bro, dat, dsb, dsz, emd, exy, fxy, gt, inb, jpx, ksm, max, mit, new, pcd, pcm, pcq, pcs, phb, phc, sew, shv, spx, stc, stx, tap, zhs and zxy. Bernina ART files can also be read. ART support is explained below.

## Testing

The PHP test suite covers the core pattern model, the encoder, and round trips for the writable formats.

```bash
php tests/run.php
```

The current run has 390 assertions. I also compared PHP output with the Python library. The encoder produced the same normalised patterns for the test cases. The synthetic fixtures for read-only formats produced the same stitches and threads.

Most files written by PHP and Python matched byte for byte. The differences involve deterministic thread order, filler threads and HUS compression. Each case is described below.

Scripts for the Python comparisons are in `tools/`. They need a local checkout of upstream pyembroidery.

```bash
python3 tools/oracle_dump.py <upstream> /tmp/py.json
php tools/oracle_dump.php /tmp/php.json
python3 tools/oracle_compare.py /tmp/py.json /tmp/php.json

python3 tools/oracle_binary.py <upstream> /tmp/pybin
php tools/oracle_binary.php /tmp/phpbin

python3 tools/oracle_formats.py <upstream> /tmp/pyfmt
php tools/oracle_formats.php /tmp/phpfmt

python3 tools/make_fixtures.py <upstream> /tmp/fixtures
python3 tools/read_fixtures.py <upstream> /tmp/fixtures /tmp/fix_py.json
php tools/read_fixtures.php /tmp/fixtures /tmp/fix_php.json
python3 tools/compare_fixtures.py /tmp/fix_py.json /tmp/fix_php.json
```

Several data tables were generated from upstream. Named colours and the thread charts for JEF, PEC, SEW, SHV and HUS are produced by `tools/generate_data.py`. Run that script after changing the pinned upstream commit. The generated files should not be edited by hand.

## Differences from upstream

This section lists the respects in which the PHP port differs from upstream pyembroidery.

- DatReader called a method that does not exist when it handled Barudan needle records. The PHP reader emits a needle change command.
- `EmbCompress::compress()` was a stub upstream. It added a header to raw data, and its own decoder could not read the result. The PHP version performs real compression. Python upstream can decompress data produced by PHP.
- HUS files were read-only upstream. The PHP library includes a HUS writer built from the reader logic. Python upstream can read files produced by the PHP writer.
- ART reading was unfinished upstream. The PHP reader opens the OLE compound file, extracts the Contents stream, reverses the byte transform and inflates the result. The inflated bytes are stored in `extras["art_contents"]` as base64. `ArtReader::getContentsBytes()` returns the raw bytes. The reader can also extract the stitch section when that section is present.
- GenericWriter treated metadata values as keys in one loop. That loop is fixed. The documented `stitch_first` and `stitch_last` templates are implemented.
- EmbPattern had a scale typo that checked the x scale twice. `getPatternMergeJumps()` also kept state between calls. Both problems are fixed.
- Several command checks compared raw command values in one place and masked values in another. The encoder, trim interpolation, PEC graphics and PMV counting now use masked commands consistently.
- Filler threads are deterministic and black. Python upstream used random filler colours.
- Thread palettes use the order in which threads first appear. Python used set order. PEC and PES files can therefore contain a different chart entry order.
- JPX placeholder threads are deterministic.
- `PecGraphics::clear()` clears the image now. Its `create()` method also calculates the row size correctly.
- PecReader stored the design name under `Name`. The standard metadata key is `name`, so converted files lost the name. The PHP reader uses `name`.
- Registry aliases now resolve during extension dispatch. This includes aliases such as `u00`, `u02`, `nc` and `art80`.
- HUS and PCM chart lookups wrap around the chart size. XXX reading stops at a control value it cannot handle. TBF writes needle numbers 10 to 15 as decimal values.
- JEF and HUS colour tables stop at the end of the file. A corrupt colour count can no longer cause a huge loop.
- The JEF writer requires a 14-character date setting.
- Encoder settings accept booleans and numeric values where Python accepts them.
- Invalid hex colours return no colour. Unsupported PES versions throw an exception.
- Pattern array append works with `$pattern[]`. Negative indexes count from the end. Sparse assignments throw an exception.
- VP3, PES, PEC and INF writers count bytes when they write string lengths. Fixed label fields are shortened by bytes. UTF-8 names and thread descriptions survive a round trip.
- Readers and writers no longer assume that every stream starts at position zero where a format stores absolute offsets. PES checks its PEC block position before it reads the block.
- Empty patterns can be written as JEF files. The PEC reader handles the marker used for a design with no colours.
- The PEC writer writes its terminator when a pattern has no END command. DST, EXP and PEC writers no longer move the tracked needle position for commands without stitch displacement.
- The DST writer drops speed commands under normal encoding. Its header stays inside the 512-byte header block when names or extended lines are long.
- `EmbEncoder` resets its state at the start of each transcode call. `EmbCompress` resets its bit position before each decompression. GenericWriter writes closing templates at the end of a document. Its numeric format handling follows Python rules for signs, zero padding, precision and centring.

## Known limits

The readers for PCD, PCM, PCQ and PCS came from upstream. Upstream notes that the record layout was never checked against files produced by Wilcom software. I found no sample files or clear specification that would let me verify those readers. Treat those four formats as unverified.

The rest of the ART format is also unresolved. The Contents stream can be recovered, and the stitch section can be read when present. The internal object model remains undocumented in the sources I could find.

PHP cannot overload `+=` for objects. Use `add()` when a pattern should change in place. Use `plus()` when a merged copy is needed.

## Author
I am the lead developer at [Oowia Print On Demand](https://www.oowia.com). My work there involves print on demand and custom embroidery tooling, which is how this port started. I plan to keep porting useful libraries to PHP as time allows.

Bug reports are welcome. A small sample file that reproduces a problem is especially useful, since several embroidery formats are still understood mainly through samples.

## Licence

MIT. Upstream credits are listed in `NOTICE.md`.