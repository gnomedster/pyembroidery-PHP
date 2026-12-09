<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/EmbCompress.py - the obscure HUS compression
 * (Huffman + back-references), written from the ground up in pure
 * Python upstream. No compiled element required.
 *
 * PHP deviation: decompress() returns a byte string instead of
 * Python's list of ints; expand() likewise.
 */
final class EmbCompress
{
    public static function expand(string $data, ?int $uncompressedSize = null): string
    {
        $compressor = new self();
        return $compressor->decompress($data, $uncompressedSize);
    }

    /**
     * Compresses data into the HUS Huffman/LZ stream format understood
     * by expand() above (and by upstream Python's expand()).
     *
     * Upstream's compress() is a stub (6-byte header + raw bytes) whose
     * output does NOT round-trip through its own expand(). This is a
     * real encoder: greedy LZ77 matches (3..256 bytes) + literal
     * tokens, per-block canonical Huffman tables (complete codes built
     * from token frequencies), MSB-first bit packing. Blocks hold at
     * most 60000 tokens.
     */
    public static function compress(string $data): string
    {
        $tokens = self::tokenize($data);
        $writer = new EmbCompressBitWriter();
        $blockSize = 60000;
        $total = count($tokens);
        for ($offset = 0; $offset < $total; $offset += $blockSize) {
            $blockTokens = array_slice($tokens, $offset, $blockSize);
            self::writeBlock($writer, $blockTokens);
        }
        return $writer->finish();
    }

    /**
     * Greedy LZ77 tokenization. Tokens are
     * ['lit', byte] | ['match', length, backDistance] | ['end'].
     *
     * @return list<array>
     */
    private static function tokenize(string $data): array
    {
        $n = strlen($data);
        $tokens = [];
        /** @var array<string, list<int>> $indexByTriplet */
        $indexByTriplet = [];
        $register = function (int $pos) use (&$indexByTriplet, $data, $n): void {
            if ($pos + 2 < $n) {
                $indexByTriplet[substr($data, $pos, 3)][] = $pos;
            }
        };

        $i = 0;
        while ($i < $n) {
            $bestLen = 0;
            $bestBack = 0;
            if ($i + 2 < $n) {
                $key = substr($data, $i, 3);
                $candidates = $indexByTriplet[$key] ?? [];
                $examined = 0;
                // Most recent candidates first (smallest back distance).
                for ($c = count($candidates) - 1; $c >= 0 && $examined < 32; $c--, $examined++) {
                    $pos = $candidates[$c];
                    $back = $i - $pos;
                    if ($back <= 0) {
                        continue;
                    }
                    $maxLen = min(256, $n - $i);
                    $len = 0;
                    while ($len < $maxLen && $data[$pos + $len] === $data[$i + $len]) {
                        $len++;
                    }
                    if ($len > $bestLen || ($len === $bestLen && $len >= 3 && $back < $bestBack)) {
                        $bestLen = $len;
                        $bestBack = $back;
                    }
                    if ($bestLen === $maxLen) {
                        break;
                    }
                }
            }
            if ($bestLen >= 3) {
                $tokens[] = ['match', $bestLen, $bestBack];
                for ($k = 0; $k < $bestLen; $k++) {
                    $register($i + $k);
                }
                $i += $bestLen;
            } else {
                $tokens[] = ['lit', ord($data[$i])];
                $register($i);
                $i++;
            }
        }
        $tokens[] = ['end'];
        return $tokens;
    }

    /**
     * Assigns a complete prefix code length to each used symbol:
     * most frequent symbols get the shorter length. With n symbols,
     * L = ceil(log2(n)) and (2^L - n) symbols get length L-1, the rest
     * L, which satisfies Kraft equality. The single-symbol case uses
     * length 1 (the decoder table then only ever resolves code 0,
     * which is the only code emitted).
     *
     * @param array<int, int> $frequencies symbol => frequency
     * @return array<int, int> symbol => code length
     */
    private static function completeCodeLengths(array $frequencies): array
    {
        $symbols = array_keys($frequencies);
        usort($symbols, function (int $a, int $b) use ($frequencies) {
            return ($frequencies[$b] <=> $frequencies[$a]) ?: ($a <=> $b);
        });
        $n = count($symbols);
        if ($n === 0) {
            return [];
        }
        if ($n === 1) {
            return [$symbols[0] => 1];
        }
        $top = 0;
        while ((1 << $top) < $n) {
            $top++;
        }
        $shortCount = (1 << $top) - $n;
        $lengths = [];
        foreach ($symbols as $idx => $sym) {
            $lengths[$sym] = $idx < $shortCount ? $top - 1 : $top;
        }
        return $lengths;
    }

    /**
     * Canonical Huffman codes for the given lengths, matching the
     * decoder's table order (length ascending, then symbol ascending).
     *
     * @param array<int, int> $lengths symbol => length (only used symbols)
     * @return array<int, array{0:int,1:int}> symbol => [code, length]
     */
    private static function canonicalCodes(array $lengths): array
    {
        if (count($lengths) === 0) {
            return [];
        }
        $maxLen = max($lengths);
        $blCount = array_fill(0, $maxLen + 1, 0);
        foreach ($lengths as $len) {
            $blCount[$len]++;
        }
        $nextCode = array_fill(0, $maxLen + 1, 0);
        $code = 0;
        for ($bits = 1; $bits <= $maxLen; $bits++) {
            $code = ($code + $blCount[$bits - 1]) << 1;
            $nextCode[$bits] = $code;
        }
        ksort($lengths);
        $codes = [];
        foreach ($lengths as $sym => $len) {
            $codes[$sym] = [$nextCode[$len], $len];
            $nextCode[$len]++;
        }
        return $codes;
    }

    /** Encodes a code length in the decoder's variable-length format. */
    private static function writeVariableLength(EmbCompressBitWriter $writer, int $len): void
    {
        if ($len < 7) {
            $writer->writeBits($len, 3);
            return;
        }
        $writer->writeBits(7, 3);
        for ($k = 7; $k < $len; $k++) {
            $writer->writeBits(1, 1);
        }
        $writer->writeBits(0, 1);
    }

    /**
     * Writes one block: token count, character-length Huffman table,
     * character Huffman table, distance Huffman table, then tokens.
     *
     * @param list<array> $blockTokens
     */
    private static function writeBlock(EmbCompressBitWriter $writer, array $blockTokens): void
    {
        // Frequencies.
        $charFreq = [];
        $distFreq = [];
        foreach ($blockTokens as $token) {
            if ($token[0] === 'lit') {
                $charFreq[$token[1]] = ($charFreq[$token[1]] ?? 0) + 1;
            } elseif ($token[0] === 'match') {
                $sym = 253 + $token[1];
                $charFreq[$sym] = ($charFreq[$sym] ?? 0) + 1;
                [$dsym] = self::distanceSymbol($token[2]);
                $distFreq[$dsym] = ($distFreq[$dsym] ?? 0) + 1;
            } else { // end
                $charFreq[510] = ($charFreq[510] ?? 0) + 1;
            }
        }

        // Character code lengths over the full 0..510 symbol range.
        $charLengths = array_fill(0, 511, 0);
        foreach (self::completeCodeLengths($charFreq) as $sym => $len) {
            $charLengths[$sym] = $len;
        }
        $charCodes = self::canonicalCodes(array_filter($charLengths, fn($l) => $l > 0));

        // Operations encoding the character lengths via the
        // length-Huffman layer (0=skip1, 1=skip3+4bits, 2=skip20+9bits,
        // >=3 means code length c-2 at the current index).
        $ops = self::buildLengthOps($charLengths);

        $lhFreq = [];
        foreach ($ops as [$c]) {
            $lhFreq[$c] = ($lhFreq[$c] ?? 0) + 1;
        }
        $lhLengthsBySymbol = self::completeCodeLengths($lhFreq);
        $lhCount = (max(array_keys($lhFreq)) + 1);
        $lhLengths = array_fill(0, $lhCount, 0);
        foreach ($lhLengthsBySymbol as $sym => $len) {
            $lhLengths[$sym] = $len;
        }
        $lhCodes = self::canonicalCodes($lhLengthsBySymbol);

        // Distance code lengths.
        $distLengths = [];
        $distCodes = [];
        $distCount = 0;
        if (count($distFreq) > 0) {
            $distCount = max(array_keys($distFreq)) + 1;
            foreach (self::completeCodeLengths($distFreq) as $sym => $len) {
                $distLengths[$sym] = $len;
            }
            $distCodes = self::canonicalCodes($distLengths);
        }

        // ---- Emit block header ----
        $writer->writeBits(count($blockTokens), 16);

        // Character-length Huffman table (with the index-3 skip rule).
        $writer->writeBits($lhCount, 5);
        for ($idx = 0; $idx < $lhCount; $idx++) {
            if ($idx === 3) {
                $writer->writeBits(0, 2); // skip 0 entries at index 3
            }
            self::writeVariableLength($writer, $lhLengths[$idx]);
        }

        // Character Huffman table (511 entries via ops).
        $writer->writeBits(511, 9);
        foreach ($ops as [$c, $extra, $extraBits]) {
            if (!isset($lhCodes[$c])) {
                throw new \RuntimeException("Internal: missing length code for {$c}");
            }
            [$ccode, $clen] = $lhCodes[$c];
            $writer->writeBits($ccode, $clen);
            if ($extraBits > 0) {
                $writer->writeBits($extra, $extraBits);
            }
        }

        // Distance Huffman table.
        if ($distCount === 0) {
            $writer->writeBits(0, 5);
            $writer->writeBits(0, 5);
        } else {
            $writer->writeBits($distCount, 5);
            for ($idx = 0; $idx < $distCount; $idx++) {
                self::writeVariableLength($writer, $distLengths[$idx] ?? 0);
            }
        }

        // ---- Emit tokens ----
        foreach ($blockTokens as $token) {
            if ($token[0] === 'lit') {
                $sym = $token[1];
                [$code, $len] = $charCodes[$sym];
                $writer->writeBits($code, $len);
            } elseif ($token[0] === 'match') {
                $sym = 253 + $token[1];
                [$code, $len] = $charCodes[$sym];
                $writer->writeBits($code, $len);
                [$dsym, $dextra, $dbits] = self::distanceSymbol($token[2]);
                [$dcode, $dlen] = $distCodes[$dsym];
                $writer->writeBits($dcode, $dlen);
                if ($dbits > 0) {
                    $writer->writeBits($dextra, $dbits);
                }
            } else {
                [$code, $len] = $charCodes[510];
                $writer->writeBits($code, $len);
            }
        }
    }

    /**
     * Builds the length-layer operations for a char-lengths array.
     *
     * @param list<int> $charLengths
     * @return list<array{0:int,1:int,2:int}>
     */
    private static function buildLengthOps(array $charLengths): array
    {
        $ops = [];
        $n = count($charLengths);
        $i = 0;
        while ($i < $n) {
            if ($charLengths[$i] > 0) {
                $ops[] = [$charLengths[$i] + 2, 0, 0];
                $i++;
                continue;
            }
            $run = 0;
            while ($i + $run < $n && $charLengths[$i + $run] === 0) {
                $run++;
            }
            while ($run > 0) {
                if ($run === 1) {
                    $ops[] = [0, 0, 0];
                    $run -= 1;
                } elseif ($run === 2) {
                    $ops[] = [0, 0, 0];
                    $ops[] = [0, 0, 0];
                    $run -= 2;
                } elseif ($run <= 18) {
                    $ops[] = [1, $run - 3, 4];
                    $run = 0;
                } else {
                    $chunk = min($run, 531);
                    $ops[] = [2, $chunk - 20, 9];
                    $run -= $chunk;
                }
            }
            // Advance past the zero run whose ops were just emitted.
            while ($i < $n && $charLengths[$i] === 0) {
                $i++;
            }
        }
        return $ops;
    }

    /**
     * Maps a back distance to [symbol, extraValue, extraBits] for the
     * decoder's getPosition(): p = back-1; symbol 0 if p==0 else the
     * unique s with 2^(s-1) <= p < 2^s, extra = p - 2^(s-1) in s-1 bits.
     *
     * @return array{0:int,1:int,2:int}
     */
    private static function distanceSymbol(int $back): array
    {
        $p = $back - 1;
        if ($p <= 0) {
            return [0, 0, 0];
        }
        $s = 1;
        while ((1 << $s) <= $p) {
            $s++;
        }
        return [$s, $p - (1 << ($s - 1)), $s - 1];
    }

    private int $bitPosition = 0;
    private string $inputData = '';
    private int $blockElements = 0;

    private ?Huffman $characterHuffman = null;
    private ?Huffman $distanceHuffman = null;

    public function getBits(int $startPosInBits, int $length): int
    {
        $endPosInBits = $startPosInBits + $length - 1;
        $startPosInBytes = intdiv($startPosInBits, 8);
        $endPosInBytes = intdiv($endPosInBits, 8);
        $value = 0;
        $dataLen = strlen($this->inputData);
        for ($i = $startPosInBytes; $i <= $endPosInBytes; $i++) {
            $value <<= 8;
            if ($i < $dataLen) {
                $value |= ord($this->inputData[$i]) & 0xFF;
            }
        }
        $unusedBitsRightOfSample = (8 - (($endPosInBits + 1) % 8)) % 8;
        $maskSampleBits = (1 << $length) - 1;
        return ($value >> $unusedBitsRightOfSample) & $maskSampleBits;
    }

    public function pop(int $bitCount): int
    {
        $value = $this->peek($bitCount);
        $this->slide($bitCount);
        return $value;
    }

    public function peek(int $bitCount): int
    {
        return $this->getBits($this->bitPosition, $bitCount);
    }

    public function slide(int $bitCount): void
    {
        $this->bitPosition += $bitCount;
    }

    public function readVariableLength(): int
    {
        $m = $this->pop(3);
        if ($m !== 7) {
            return $m;
        }
        for ($q = 0; $q < 13; $q++) { // max read is 16 bit, 3 bits already used. It can't exceed 16-3
            $s = $this->pop(1);
            if ($s === 1) {
                $m += 1;
            } else {
                break;
            }
        }
        return $m;
    }

    public function loadCharacterLengthHuffman(): Huffman
    {
        $count = $this->pop(5);
        if ($count === 0) {
            $v = $this->pop(5);
            return new Huffman(null, $v);
        }
        $huffmanCodeLengths = array_fill(0, $count, 0);
        $index = 0;
        while ($index < $count) {
            if ($index === 3) { // Special index 3, skip up to 3 elements.
                $index += $this->pop(2);
            }
            $huffmanCodeLengths[$index] = $this->readVariableLength();
            $index += 1;
        }
        $huffman = new Huffman($huffmanCodeLengths, 8);
        $huffman->buildTable();
        return $huffman;
    }

    public function loadCharacterHuffman(Huffman $lengthHuffman): Huffman
    {
        $count = $this->pop(9);
        if ($count === 0) {
            $v = $this->pop(9);
            return new Huffman(null, $v);
        }
        $huffmanCodeLengths = array_fill(0, $count, 0);
        $index = 0;
        while ($index < $count) {
            [$c, $len] = $lengthHuffman->lookup($this->peek(16));
            $this->slide($len);
            if ($c === 0) { // C == 0, skip 1.
                $c = 1;
                $index += $c;
            } elseif ($c === 1) { // C == 1, skip 3 + read(4)
                $c = 3 + $this->pop(4);
                $index += $c;
            } elseif ($c === 2) { // C == 2, skip 20 + read(9)
                $c = 20 + $this->pop(9);
                $index += $c;
            } else {
                $c -= 2;
                $huffmanCodeLengths[$index] = $c;
                $index += 1;
            }
        }
        $huffman = new Huffman($huffmanCodeLengths);
        $huffman->buildTable();
        return $huffman;
    }

    public function loadDistanceHuffman(): Huffman
    {
        $count = $this->pop(5);
        if ($count === 0) {
            $v = $this->pop(5);
            return new Huffman(null, $v);
        }
        $index = 0;
        $lengths = array_fill(0, $count, 0);
        for ($i = 0; $i < $count; $i++) {
            $lengths[$index] = $this->readVariableLength();
            $index += 1;
        }
        $huffman = new Huffman($lengths);
        $huffman->buildTable();
        return $huffman;
    }

    public function loadBlock(): void
    {
        $this->blockElements = $this->pop(16);
        $characterLengthHuffman = $this->loadCharacterLengthHuffman();
        $this->characterHuffman = $this->loadCharacterHuffman($characterLengthHuffman);
        $this->distanceHuffman = $this->loadDistanceHuffman();
    }

    public function getToken(): int
    {
        if ($this->blockElements <= 0) {
            $this->loadBlock();
        }
        $this->blockElements -= 1;
        [$value, $len] = $this->characterHuffman->lookup($this->peek(16));
        $this->slide($len);
        return $value;
    }

    public function getPosition(): int
    {
        [$value, $len] = $this->distanceHuffman->lookup($this->peek(16));
        $this->slide($len);
        if ($value === 0) {
            return 0;
        }
        $v = $value - 1;
        $v = (1 << $v) + $this->pop($v);
        return $v;
    }

    public function decompress(string $inputData, ?int $uncompressedSize = null): string
    {
        // Reset all run state so one instance can be reused safely
        // (upstream never resets bitPosition, corrupting later calls).
        $this->bitPosition = 0;
        $this->characterHuffman = null;
        $this->distanceHuffman = null;
        $this->inputData = $inputData;
        /** @var list<int> $outputData */
        $outputData = [];
        $this->blockElements = -1;
        $bitsTotal = strlen($inputData) * 8;
        while ($bitsTotal > $this->bitPosition && ($uncompressedSize === null || count($outputData) <= $uncompressedSize)) {
            $character = $this->getToken();
            if ($character <= 255) { // literal.
                $outputData[] = $character;
            } elseif ($character === 510) {
                break; // END
            } else {
                $length = $character - 253; // Min length is 3. 256-253=3.
                $back = $this->getPosition() + 1;
                $position = count($outputData) - $back;
                if ($position < 0) {
                    throw new \RuntimeException("Corrupt EmbCompress stream: back-reference {$back} exceeds output");
                }
                if ($back > $length) {
                    // Entire lookback is already within output data.
                    for ($k = 0; $k < $length; $k++) {
                        $outputData[] = $outputData[$position + $k];
                    }
                } else {
                    // Will read & write the same data at some point.
                    for ($i = $position; $i < $position + $length; $i++) {
                        $outputData[] = $outputData[$i];
                    }
                }
            }
        }
        $bytes = '';
        foreach ($outputData as $b) {
            $bytes .= chr($b & 0xFF);
        }
        return $bytes;
    }
}

/**
 * Huffman table from upstream EmbCompress.Huffman.
 */
final class Huffman
{
    /** @var list<int>|null */
    public ?array $lengths;
    public int $defaultValue;
    /** @var list<int>|null */
    public ?array $table = null;
    public int $tableWidth = 0;

    /**
     * @param list<int>|null $lengths
     */
    public function __construct(?array $lengths = null, int $value = 0)
    {
        $this->defaultValue = $value;
        $this->lengths = $lengths;
    }

    public function buildTable(): void
    {
        /** Build an index huffman table based on the lengths. lowest index value wins in a tie. */
        if ($this->lengths === null || count($this->lengths) === 0 || max($this->lengths) === 0) {
            // Degenerate table (corrupt stream): lookup() will raise a
            // clear error instead of PHP warnings on empty max().
            $this->table = [];
            $this->tableWidth = 0;
            return;
        }
        $this->tableWidth = max($this->lengths);
        $this->table = [];
        $size = 1 << $this->tableWidth;
        for ($bitLength = 1; $bitLength <= $this->tableWidth; $bitLength++) {
            $size = intdiv($size, 2);
            $count = count($this->lengths);
            for ($lenIndex = 0; $lenIndex < $count; $lenIndex++) {
                $length = $this->lengths[$lenIndex];
                if ($length === $bitLength) {
                    for ($k = 0; $k < $size; $k++) {
                        $this->table[] = $lenIndex;
                    }
                }
            }
        }
    }

    /**
     * Lookup into the index, returns [value, length].
     * Must be requested with 2 bytes. @return array{0:int,1:int}
     */
    public function lookup(int $byteLookup): array
    {
        if ($this->table === null) {
            return [$this->defaultValue, 0];
        }
        if ($this->tableWidth <= 0 || $this->tableWidth > 16) {
            throw new \RuntimeException("Corrupt EmbCompress stream: invalid Huffman table width {$this->tableWidth}");
        }
        $idx = $byteLookup >> (16 - $this->tableWidth);
        if (!isset($this->table[$idx])) {
            throw new \RuntimeException("Corrupt EmbCompress stream: Huffman lookup out of range");
        }
        $v = $this->table[$idx];
        return [$v, $this->lengths[$v]];
    }
}

/**
 * MSB-first bit writer for EmbCompress::compress().
 */
final class EmbCompressBitWriter
{
    private string $out = '';
    private int $cur = 0;
    private int $filled = 0; // bits already in $cur (from the top)

    public function writeBits(int $value, int $len): void
    {
        if ($len <= 0) {
            return;
        }
        $remaining = $len;
        while ($remaining > 0) {
            $take = min($remaining, 8 - $this->filled);
            $shift = $remaining - $take;
            $chunk = ($value >> $shift) & ((1 << $take) - 1);
            $this->cur |= $chunk << (8 - $this->filled - $take);
            $this->filled += $take;
            $remaining -= $take;
            if ($this->filled === 8) {
                $this->out .= chr($this->cur & 0xFF);
                $this->cur = 0;
                $this->filled = 0;
            }
        }
    }

    public function finish(): string
    {
        if ($this->filled > 0) {
            $this->out .= chr($this->cur & 0xFF);
            $this->cur = 0;
            $this->filled = 0;
        }
        return $this->out;
    }
}
